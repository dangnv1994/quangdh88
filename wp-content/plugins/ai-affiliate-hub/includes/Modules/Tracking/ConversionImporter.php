<?php
/**
 * Validate and import confirmed conversions from affiliate reports.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Tracking;

use AiAffiliateHub\Core\Database;

defined( 'ABSPATH' ) || exit;

class ConversionImporter {
	const MAX_ROWS = 5000;

	/**
	 * Validate and import rows from a CSV file.
	 *
	 * Required columns: network, order_id, amount, commission, currency.
	 * Optional columns: click_id, country, converted_at.
	 *
	 * @param string $file_path Uploaded temporary file path.
	 * @return int|\WP_Error Number of rows processed on success.
	 */
	public function import_file( $file_path ) {
		if ( ! is_string( $file_path ) || ! is_file( $file_path ) || ! is_readable( $file_path ) || filesize( $file_path ) > 2 * MB_IN_BYTES ) {
			return new \WP_Error( 'aah_csv_file_invalid', __( 'The CSV file is missing, unreadable, or larger than 2 MB.', 'ai-affiliate-hub' ) );
		}

		$handle = fopen( $file_path, 'r' );
		if ( false === $handle ) {
			return new \WP_Error( 'aah_csv_open_failed', __( 'The CSV file could not be opened.', 'ai-affiliate-hub' ) );
		}

		$headers = fgetcsv( $handle, 0, ',', '"', '' );
		if ( ! is_array( $headers ) ) {
			fclose( $handle );
			return new \WP_Error( 'aah_csv_headers_missing', __( 'The CSV file must include a header row.', 'ai-affiliate-hub' ) );
		}

		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] );
		$headers    = array_map(
			static function ( $header ) {
				return sanitize_key( trim( (string) $header ) );
			},
			$headers
		);
		$required = array( 'network', 'order_id', 'amount', 'commission', 'currency' );
		if ( count( $headers ) !== count( array_unique( $headers ) ) || array_diff( $required, $headers ) ) {
			fclose( $handle );
			return new \WP_Error(
				'aah_csv_headers_invalid',
				__( 'CSV headers must include unique network, order_id, amount, commission, and currency columns.', 'ai-affiliate-hub' )
			);
		}

		$indexes = array_flip( $headers );
		$rows    = array();
		$errors  = array();
		$line    = 1;
		$data_rows = 0;

		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
			++$line;
			if ( array( null ) === $row || ( 1 === count( $row ) && '' === trim( (string) $row[0] ) ) ) {
				continue;
			}

			++$data_rows;
			if ( $data_rows > self::MAX_ROWS ) {
				$errors[] = sprintf(
					/* translators: %d: maximum supported CSV data rows */
					__( 'CSV import is limited to %d data rows.', 'ai-affiliate-hub' ),
					self::MAX_ROWS
				);
				break;
			}

			if ( count( $row ) !== count( $headers ) ) {
				$errors[] = sprintf(
					/* translators: %d: CSV line number */
					__( 'Line %d has a different number of fields than the header.', 'ai-affiliate-hub' ),
					$line
				);
				continue;
			}

			$data = array();
			foreach ( $indexes as $key => $index ) {
				$data[ $key ] = trim( (string) $row[ $index ] );
			}

			$validated = $this->validate_row( $data, $line );
			if ( is_wp_error( $validated ) ) {
				$errors[] = $validated->get_error_message();
				continue;
			}

			$key = $validated['network'] . ':' . $validated['order_id'];
			if ( isset( $rows[ $key ] ) ) {
				$errors[] = sprintf(
					/* translators: %d: CSV line number */
					__( 'Line %d duplicates a network/order_id already in this file.', 'ai-affiliate-hub' ),
					$line
				);
				continue;
			}
			$rows[ $key ] = $validated;
		}

		fclose( $handle );

		if ( $errors ) {
			if ( count( $errors ) > 100 ) {
				$errors = array_slice( $errors, 0, 100 );
				$errors[] = __( 'Only the first 100 row errors are shown. No rows were imported.', 'ai-affiliate-hub' );
			}
			return new \WP_Error( 'aah_csv_rows_invalid', implode( ' ', $errors ) );
		}
		if ( ! $rows ) {
			return new \WP_Error( 'aah_csv_no_rows', __( 'The CSV file contains no conversion rows.', 'ai-affiliate-hub' ) );
		}

		return $this->save_rows( array_values( $rows ) );
	}

	/**
	 * Validate one reported conversion.
	 *
	 * @param array $data CSV row.
	 * @param int   $line CSV line number.
	 * @return array|\WP_Error
	 */
	private function validate_row( $data, $line ) {
		$network   = sanitize_key( $data['network'] );
		$order_id  = sanitize_text_field( $data['order_id'] );
		$currency  = strtoupper( sanitize_text_field( $data['currency'] ) );
		$amount    = $data['amount'];
		$commission = $data['commission'];

		if ( '' === $network || '' === $order_id || strlen( $order_id ) > 128 ) {
			return $this->row_error( $line, __( 'Network and order_id are required; order_id is limited to 128 characters.', 'ai-affiliate-hub' ) );
		}

		if ( ! preg_match( '/^\d+(?:\.\d{1,6})?$/', $amount ) || ! preg_match( '/^-?\d+(?:\.\d{1,6})?$/', $commission ) ) {
			return $this->row_error( $line, __( 'Amount must be non-negative and commission must be numeric, with up to 6 decimal places.', 'ai-affiliate-hub' ) );
		}

		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) ) {
			return $this->row_error( $line, __( 'Currency must be a three-letter code, such as VND or USD.', 'ai-affiliate-hub' ) );
		}

		$country  = isset( $data['country'] ) ? strtoupper( sanitize_text_field( $data['country'] ) ) : '';
		$click_id = isset( $data['click_id'] ) ? sanitize_text_field( $data['click_id'] ) : '';
		if ( ( '' !== $country && ! preg_match( '/^[A-Z]{2}$/', $country ) ) || strlen( $click_id ) > 36 ) {
			return $this->row_error( $line, __( 'Country must be a two-letter code and click_id is limited to 36 characters.', 'ai-affiliate-hub' ) );
		}

		$converted_at = isset( $data['converted_at'] ) && '' !== $data['converted_at'] ? $data['converted_at'] : current_time( 'mysql' );
		$date         = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $converted_at, wp_timezone() );
		$date_errors  = \DateTimeImmutable::getLastErrors();
		if ( ! $date || ( is_array( $date_errors ) && ( $date_errors['warning_count'] || $date_errors['error_count'] ) ) || $date->format( 'Y-m-d H:i:s' ) !== $converted_at ) {
			return $this->row_error( $line, __( 'converted_at must use YYYY-MM-DD HH:MM:SS in the WordPress site timezone.', 'ai-affiliate-hub' ) );
		}

		return array(
			'network'     => $network,
			'order_id'    => $order_id,
			'click_id'    => $click_id,
			'amount'      => $amount,
			'commission'  => $commission,
			'currency'    => $currency,
			'country'     => $country,
			'converted_at' => $converted_at,
		);
	}

	/**
	 * Format a row validation error.
	 *
	 * @param int    $line    CSV line number.
	 * @param string $message Validation detail.
	 * @return \WP_Error
	 */
	private function row_error( $line, $message ) {
		return new \WP_Error(
			'aah_csv_row_invalid',
			sprintf(
				/* translators: 1: CSV line number, 2: validation error */
				__( 'Line %1$d: %2$s', 'ai-affiliate-hub' ),
				$line,
				$message
			)
		);
	}

	/**
	 * Save validated rows atomically; repeat imports update the same order.
	 *
	 * @param array $rows Validated conversion rows.
	 * @return int|\WP_Error
	 */
	private function save_rows( $rows ) {
		global $wpdb;

		$table = Database::table_name( 'conversions' );
		if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
			return new \WP_Error( 'aah_conversion_transaction_failed', __( 'The conversion import could not be started.', 'ai-affiliate-hub' ) );
		}

		foreach ( $rows as $row ) {
			$query = $wpdb->prepare(
				"INSERT INTO {$table}
				(network, order_id, click_id, amount, commission, currency, country, converted_at, imported_at)
				VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
				ON DUPLICATE KEY UPDATE
				click_id = VALUES(click_id),
				amount = VALUES(amount),
				commission = VALUES(commission),
				currency = VALUES(currency),
				country = VALUES(country),
				converted_at = VALUES(converted_at),
				imported_at = VALUES(imported_at)",
				$row['network'],
				$row['order_id'],
				$row['click_id'],
				$row['amount'],
				$row['commission'],
				$row['currency'],
				$row['country'],
				$row['converted_at'],
				current_time( 'mysql' )
			);

			if ( false === $wpdb->query( $query ) ) {
				$wpdb->query( 'ROLLBACK' );
				error_log( 'AI Affiliate Hub: Conversion import failed. ' . $wpdb->last_error );
				return new \WP_Error( 'aah_conversion_save_failed', __( 'The conversion report could not be saved. No rows were imported.', 'ai-affiliate-hub' ) );
			}
		}

		if ( false === $wpdb->query( 'COMMIT' ) ) {
			$wpdb->query( 'ROLLBACK' );
			error_log( 'AI Affiliate Hub: Conversion import transaction could not be committed. ' . $wpdb->last_error );
			return new \WP_Error( 'aah_conversion_commit_failed', __( 'The conversion report could not be committed.', 'ai-affiliate-hub' ) );
		}

		return count( $rows );
	}
}
