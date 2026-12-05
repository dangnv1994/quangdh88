<?php
/**
 * Import Shopee offer pages into Affiliate Links.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Shopee;

use AiAffiliateHub\Integrations\OpenAI\OpenAI;

defined( 'ABSPATH' ) || exit;

class Importer {
	const DAILY_IMPORT_LIMIT = 100;

	/**
	 * Import or update one Shopee product page.
	 *
	 * @param int $page_offset API page offset.
	 * @return array|\WP_Error
	 */
	public function import_page( $page_offset = 0 ) {
		$page = ( new Shopee() )->list_products( $page_offset );
		if ( is_wp_error( $page ) ) {
			return $page;
		}

		$products          = isset( $page['products'] ) && is_array( $page['products'] ) ? $page['products'] : array();
		$descriptions      = array();
		$needs_description = array();
		$existing_ids      = array();
		$seen_item_ids     = array();
		$daily_count       = $this->get_daily_import_count();
		if ( is_wp_error( $daily_count ) ) {
			return $daily_count;
		}
		$new_candidates    = 0;
		$limit_reached     = false;

		foreach ( $products as $index => $product ) {
			if ( isset( $seen_item_ids[ $product['item_id'] ] ) ) {
				$existing_ids[ $index ] = -2;
				continue;
			}
			$seen_item_ids[ $product['item_id'] ] = true;

			$existing = get_posts(
				array(
					'post_type'      => 'aah_affiliate_link',
					'post_status'    => array( 'draft', 'pending', 'publish', 'private', 'trash' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_aah_shopee_item_id',
					'meta_value'     => $product['item_id'],
				)
			);
			$existing_ids[ $index ] = ! empty( $existing ) ? absint( $existing[0] ) : 0;
			$description = $existing_ids[ $index ] ? get_post_meta( $existing_ids[ $index ], '_aah_product_description', true ) : '';
			if ( '' === $description && $existing_ids[ $index ] ) {
				$description = get_post_meta( $existing_ids[ $index ], '_aah_shopee_description', true );
			}

			if ( is_string( $description ) && '' !== trim( $description ) ) {
				$descriptions[ $index ] = $description;
			} else {
				if ( ! $existing_ids[ $index ] && $daily_count + $new_candidates >= self::DAILY_IMPORT_LIMIT ) {
					$existing_ids[ $index ] = -1;
					$limit_reached          = true;
					continue;
				}
				if ( ! $existing_ids[ $index ] ) {
					++$new_candidates;
				}
				$needs_description[ $index ] = $product['name'];
			}
		}

		if ( $needs_description ) {
			$generated = ( new OpenAI() )->generate_product_descriptions( $needs_description );
			if ( is_wp_error( $generated ) ) {
				return $generated;
			}
			$descriptions = $descriptions + $generated;
		}

		$created = 0;
		$updated = 0;
		$errors  = array();

		foreach ( $products as $index => $product ) {
			$post_id = $existing_ids[ $index ];
			if ( $post_id < 0 ) {
				continue;
			}

			if ( $post_id ) {
				$update = array(
					'ID'         => $post_id,
					'post_title' => $product['name'],
				);

				$saved = wp_update_post( $update, true );
				if ( is_wp_error( $saved ) || ! $saved ) {
					$errors[] = is_wp_error( $saved ) ? $saved->get_error_message() : __( 'WordPress could not update an Affiliate Link.', 'ai-affiliate-hub' );
					continue;
				}
				++$updated;
			} else {
				$reserved = $this->reserve_daily_import_slot();
				if ( is_wp_error( $reserved ) ) {
					if ( 'aah_shopee_daily_limit_reached' === $reserved->get_error_code() ) {
						$limit_reached = true;
						continue;
					}
					return $reserved;
				}
				++$daily_count;

				$post_id = wp_insert_post(
					array(
						'post_type'    => 'aah_affiliate_link',
						'post_status'  => 'draft',
						'post_title'   => $product['name'],
						'post_content' => '',
					),
					true
				);
				if ( is_wp_error( $post_id ) || ! $post_id ) {
					$this->release_daily_import_slot();
					--$daily_count;
					$errors[] = is_wp_error( $post_id ) ? $post_id->get_error_message() : __( 'WordPress could not create an Affiliate Link.', 'ai-affiliate-hub' );
					continue;
				}
				++$created;
			}

			$meta_values = array(
				'_aah_destination_url'       => $product['offer_url'],
				'_aah_product_id'            => 0,
				'_aah_shopee_item_id'        => $product['item_id'],
				'_aah_shopee_shop_id'        => $product['shop_id'],
				'_aah_shopee_image_url'      => $product['image_url'],
				'_aah_shopee_video_url'      => $product['video_url'],
				'_aah_shopee_video_thumb'    => $product['video_thumb'],
				'_aah_shopee_price_min'      => $product['price_min'],
				'_aah_shopee_price_max'      => $product['price_max'],
				'_aah_shopee_commission_rate'=> $product['commission_rate'],
				'_aah_shopee_description'    => $descriptions[ $index ],
				'_aah_product_description'   => $descriptions[ $index ],
			);

			if ( $post_id && '' === $product['video_url'] ) {
				unset( $meta_values['_aah_shopee_video_url'], $meta_values['_aah_shopee_video_thumb'] );
			}

			foreach ( $meta_values as $meta_key => $meta_value ) {
				update_post_meta( $post_id, $meta_key, $meta_value );
			}

			$required_meta = array(
				'_aah_destination_url'     => $product['offer_url'],
				'_aah_shopee_item_id'      => $product['item_id'],
				'_aah_shopee_image_url'    => $product['image_url'],
				'_aah_product_description' => $descriptions[ $index ],
			);
			$meta_saved = true;
			foreach ( $required_meta as $meta_key => $expected_value ) {
				if ( get_post_meta( $post_id, $meta_key, true ) !== $expected_value ) {
					$meta_saved = false;
					break;
				}
			}

			if ( ! $meta_saved ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				);
				$errors[] = __( 'WordPress could not save the product link or description; the Affiliate Link was set to draft.', 'ai-affiliate-hub' );
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'aah_shopee_import_save_failed',
				sprintf(
					/* translators: %s: import errors */
					__( 'Some products in this page could not be saved: %s', 'ai-affiliate-hub' ),
					implode( ' ', array_map( 'sanitize_text_field', $errors ) )
				)
			);
		}

		return array(
			'processed'     => count( $products ),
			'created'       => $created,
			'updated'       => $updated,
			'limit_reached' => $limit_reached,
			'has_more'      => ! empty( $page['has_more'] ),
			'next_offset'   => absint( $page_offset ) + Shopee::PAGE_SIZE,
			'total_count'   => isset( $page['total_count'] ) ? absint( $page['total_count'] ) : 0,
		);
	}

	/**
	 * Count Shopee products imported today in the WordPress site timezone.
	 *
	 * @return int|\WP_Error
	 */
	public function get_daily_import_count() {
		global $wpdb;

		$today = current_time( 'Y-m-d' );
		$option_name = $this->daily_count_option_name( $today );
		$stored_count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
				$option_name
			)
		);
		if ( '' !== $wpdb->last_error ) {
			error_log( 'AI Affiliate Hub: Could not read the Shopee daily import counter. ' . $wpdb->last_error );
			return new \WP_Error( 'aah_shopee_daily_count_failed', __( 'Could not verify the number of Shopee products imported today. No products were imported; check the WordPress database error log.', 'ai-affiliate-hub' ) );
		}
		if ( null !== $stored_count ) {
			return absint( $stored_count );
		}

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT posts.ID)
				FROM {$wpdb->posts} AS posts
				INNER JOIN {$wpdb->postmeta} AS item_meta
					ON item_meta.post_id = posts.ID
					AND item_meta.meta_key = %s
				WHERE posts.post_type = %s
					AND posts.post_status IN ('draft', 'pending', 'publish', 'private', 'trash')
					AND posts.post_date >= %s
					AND posts.post_date <= %s",
				'_aah_shopee_item_id',
				'aah_affiliate_link',
				$today . ' 00:00:00',
				$today . ' 23:59:59'
			)
		);

		if ( null === $count || '' !== $wpdb->last_error ) {
			error_log( 'AI Affiliate Hub: Could not count Shopee products imported today. ' . $wpdb->last_error );
			return new \WP_Error( 'aah_shopee_daily_count_failed', __( 'Could not verify the number of Shopee products imported today. No products were imported; check the WordPress database error log.', 'ai-affiliate-hub' ) );
		}

		return absint( $count );
	}

	/**
	 * Atomically reserve one of the daily new-product import slots.
	 *
	 * @return true|\WP_Error
	 */
	public function reserve_daily_import_slot() {
		global $wpdb;

		$today = current_time( 'Y-m-d' );
		$count = $this->get_daily_import_count();
		if ( is_wp_error( $count ) ) {
			return $count;
		}

		$option_name = $this->daily_count_option_name( $today );
		$initialized = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload)
				VALUES (%s, %s, 'no')",
				$option_name,
				(string) $count
			)
		);
		if ( false === $initialized ) {
			error_log( 'AI Affiliate Hub: Could not initialize the Shopee daily import counter. ' . $wpdb->last_error );
			return new \WP_Error( 'aah_shopee_daily_count_failed', __( 'Could not reserve a Shopee import slot. Check the WordPress database error log.', 'ai-affiliate-hub' ) );
		}

		$reserved = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options}
				SET option_value = CAST(option_value AS UNSIGNED) + 1
				WHERE option_name = %s
					AND CAST(option_value AS UNSIGNED) < %d",
				$option_name,
				self::DAILY_IMPORT_LIMIT
			)
		);
		if ( false === $reserved ) {
			error_log( 'AI Affiliate Hub: Could not reserve a Shopee daily import slot. ' . $wpdb->last_error );
			return new \WP_Error( 'aah_shopee_daily_count_failed', __( 'Could not reserve a Shopee import slot. Check the WordPress database error log.', 'ai-affiliate-hub' ) );
		}
		if ( 0 === $reserved ) {
			return new \WP_Error( 'aah_shopee_daily_limit_reached', __( 'The daily limit of 100 new Shopee products has been reached.', 'ai-affiliate-hub' ) );
		}

		return true;
	}

	/**
	 * Release a reserved slot when WordPress could not create the draft.
	 *
	 * @return bool
	 */
	public function release_daily_import_slot() {
		global $wpdb;

		$released = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options}
				SET option_value = GREATEST(CAST(option_value AS UNSIGNED) - 1, 0)
				WHERE option_name = %s",
				$this->daily_count_option_name( current_time( 'Y-m-d' ) )
			)
		);
		if ( false === $released ) {
			error_log( 'AI Affiliate Hub: Could not release a Shopee daily import slot. ' . $wpdb->last_error );
			return false;
		}

		return 1 === $released;
	}

	/**
	 * Get the option name for a site-local daily counter.
	 *
	 * @param string $date Site-local date.
	 * @return string
	 */
	private function daily_count_option_name( $date ) {
		return 'aah_shopee_import_count_' . str_replace( '-', '', $date );
	}
}
