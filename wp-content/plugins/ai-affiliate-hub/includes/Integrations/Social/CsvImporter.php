<?php
/**
 * Parse CSV link imports without calling any network API.
 *
 * Required columns: network, url. Optional column: title.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Social;

defined( 'ABSPATH' ) || exit;

class CsvImporter {
	/**
	 * Parse and validate a CSV string.
	 *
	 * Invalid rows are returned as line-specific errors; valid rows remain
	 * available in the result so callers can show a preview before importing.
	 *
	 * @param string $csv CSV data.
	 * @return array|\WP_Error
	 */
	public function parse( $csv ) {
		if ( ! is_string( $csv ) || '' === trim( $csv ) ) {
			return new \WP_Error(
				'aah_empty_csv',
				__( 'The CSV file is empty.', 'ai-affiliate-hub' )
			);
		}

		$stream = fopen( 'php://temp', 'r+' );
		if ( false === $stream ) {
			return new \WP_Error(
				'aah_csv_stream_error',
				__( 'The CSV data could not be read.', 'ai-affiliate-hub' )
			);
		}

		fwrite( $stream, $csv );
		rewind( $stream );
		$headers = fgetcsv( $stream, 0, ',', '"', '' );

		if ( ! is_array( $headers ) ) {
			fclose( $stream );
			return new \WP_Error(
				'aah_csv_headers_missing',
				__( 'The CSV file must include a header row.', 'ai-affiliate-hub' )
			);
		}

		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] );
		$headers    = array_map(
			static function ( $header ) {
				return sanitize_key( trim( (string) $header ) );
			},
			$headers
		);
		$network_index = array_search( 'network', $headers, true );
		$url_index     = array_search( 'url', $headers, true );
		$title_index   = array_search( 'title', $headers, true );

		if ( false === $network_index || false === $url_index ) {
			fclose( $stream );
			return new \WP_Error(
				'aah_csv_required_columns',
				__( 'The CSV file must include network and url columns. The title column is optional.', 'ai-affiliate-hub' )
			);
		}

		$items  = array();
		$errors = array();
		$line   = 1;

		while ( false !== ( $row = fgetcsv( $stream, 0, ',', '"', '' ) ) ) {
			++$line;
			if ( array( null ) === $row || ( 1 === count( $row ) && '' === trim( (string) $row[0] ) ) ) {
				continue;
			}

			if ( count( $row ) !== count( $headers ) ) {
				$errors[] = array(
					'line'    => $line,
					'message' => __( 'The number of fields does not match the header row.', 'ai-affiliate-hub' ),
				);
				continue;
			}

			$network = $row[ $network_index ];
			$url     = $row[ $url_index ];
			$title   = false === $title_index ? '' : $row[ $title_index ];
			$item    = ( new ManualLinkAdapter() )->normalize( $network, $url, $title );

			if ( is_wp_error( $item ) ) {
				$errors[] = array(
					'line'    => $line,
					'message' => $item->get_error_message(),
				);
				continue;
			}

			$item['source'] = 'csv';
			$items[]        = $item;
		}

		fclose( $stream );

		return array(
			'items'  => $items,
			'errors' => $errors,
		);
	}
}
