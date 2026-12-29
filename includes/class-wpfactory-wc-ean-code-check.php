<?php
/**
 * EAN for WooCommerce - Code Check Class
 *
 * Finds missing, invalid, duplicated and in-store codes.
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Code_Check' ) ) :

class WPFactory_WC_EAN_Code_Check {

	/**
	 * Constructor.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function __construct() {

		// Structured data: only codes that search engines accept
		if ( 'yes' === get_option( 'alg_wc_ean_structured_data_only_valid', WPFactory_WC_EAN::get_new_store_default() ) ) {
			add_filter( 'woocommerce_structured_data_product', array( $this, 'clean_structured_data' ), 20 );
			add_filter( 'rank_math/json_ld', array( $this, 'clean_structured_data_rank_math' ), PHP_INT_MAX );
		}

		// Copied products
		if ( 'yes' === get_option( 'alg_wc_ean_duplicate_product_generate', 'no' ) ) {
			add_action( 'woocommerce_product_duplicate', array( $this, 'generate_for_copy' ) );
		}

		// Products list: open the products of a report
		if ( is_admin() ) {
			add_action( 'pre_get_posts', array( $this, 'filter_products_list' ) );
			add_action( 'admin_notices', array( $this, 'products_list_notice' ) );
		}

	}

	/**
	 * get_problems.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_problems() {
		return array(
			'missing'   => __( 'No code', 'ean-for-woocommerce' ),
			'invalid'   => __( 'Invalid code', 'ean-for-woocommerce' ),
			'duplicate' => __( 'Used more than once', 'ean-for-woocommerce' ),
			'in_store'  => __( 'In-store code', 'ean-for-woocommerce' ),
			'differs'   => __( 'Different in WooCommerce', 'ean-for-woocommerce' ),
		);
	}

	/**
	 * get_report.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 *
	 * @return  array Total number of products, and for each problem: product ID => parent ID.
	 */
	function get_report() {
		global $wpdb;
		$core = wpfactory_wc_ean()->core;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT p.ID AS id, p.post_parent AS parent_id, MAX( ean.meta_value ) AS ean, MAX( gtin.meta_value ) AS gtin
				FROM {$wpdb->posts} AS p
				LEFT JOIN {$wpdb->postmeta} AS ean ON ean.post_id = p.ID AND ean.meta_key = %s
				LEFT JOIN {$wpdb->postmeta} AS gtin ON gtin.post_id = p.ID AND gtin.meta_key = %s
				LEFT JOIN {$wpdb->posts} AS parent ON parent.ID = p.post_parent
				WHERE p.post_type IN ( 'product', 'product_variation' ) AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND ( p.post_type = 'product' OR parent.post_status NOT IN ( 'trash', 'auto-draft' ) )
				GROUP BY p.ID, p.post_parent
				ORDER BY p.ID",
				$core->ean_key,
				WPFactory_WC_EAN_GTIN::GTIN_KEY
			)
		);

		$variables = array_flip( array_filter( array_map( 'intval', wp_list_pluck( $rows, 'parent_id' ) ) ) );
		$problems  = array_fill_keys( array_keys( $this->get_problems() ), array() );
		$used      = array();
		foreach ( $rows as $row ) {
			$id     = (int) $row->id;
			$parent = (int) $row->parent_id;
			$ean    = (string) $row->ean;
			if ( '' === $ean ) {
				// A variable product is not sold by itself, i.e., its variations need the codes
				if ( ! isset( $variables[ $id ] ) ) {
					$problems['missing'][ $id ] = $parent;
				}
				continue;
			}
			$used[ $ean ][ $id ] = $parent;
			if ( ! $core->is_valid_ean( $ean, $id ) ) {
				$problems['invalid'][ $id ] = $parent;
			} elseif ( $core->is_gtin( $ean ) && $core->is_in_store_code( $ean ) ) {
				$problems['in_store'][ $id ] = $parent;
			}
			if ( ! empty( $row->gtin ) && $core->normalize_code( $row->gtin ) !== $core->normalize_code( $ean ) ) {
				$problems['differs'][ $id ] = $parent;
			}
		}
		foreach ( $used as $products ) {
			if ( count( $products ) < 2 ) {
				continue;
			}
			foreach ( $products as $id => $parent ) {
				$problems['duplicate'][ $id ] = $parent;
			}
		}

		return array(
			'total'    => count( $rows ),
			'problems' => $problems,
		);
	}

	/**
	 * clean_structured_data.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function clean_structured_data( $markup ) {
		if ( ! is_array( $markup ) ) {
			return $markup;
		}
		$core = wpfactory_wc_ean()->core;
		$ours = false;
		foreach ( array( 'gtin8', 'gtin12', 'gtin13', 'gtin14', 'gtin' ) as $key ) {
			if ( ! isset( $markup[ $key ] ) ) {
				continue;
			}
			if (
				! $core->is_gtin( $markup[ $key ] ) ||
				$core->is_in_store_code( $markup[ $key ] ) ||
				( 'gtin' === $key && $ours ) // the same product must not have two codes
			) {
				unset( $markup[ $key ] );
				continue;
			}
			$markup[ $key ] = $core->normalize_code( $markup[ $key ] );
			$ours           = true;
		}
		return $markup;
	}

	/**
	 * clean_structured_data_rank_math.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function clean_structured_data_rank_math( $data ) {
		if ( ! empty( $data['richSnippet']['@type'] ) && 'Product' === $data['richSnippet']['@type'] ) {
			$data['richSnippet'] = $this->clean_structured_data( $data['richSnippet'] );
		}
		return $data;
	}

	/**
	 * generate_for_copy.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function generate_for_copy( $duplicate ) {
		$tools = wpfactory_wc_ean()->core->product_tools;
		$data  = $tools->get_generate_data();
		foreach ( array_merge( array( $duplicate->get_id() ), $duplicate->get_children() ) as $product_id ) {
			$ean = wpfactory_wc_ean()->core->get_ean( $product_id );
			if ( '' !== $ean && ! wpfactory_wc_ean()->core->get_product_id_by_ean( $ean, $product_id ) ) {
				continue; // e.g., it got its own code from an automatic action
			}
			$ean = $tools->generate_ean( $product_id, $data );
			wpfactory_wc_ean()->core->set_ean( $product_id, $ean );
		}
	}

	/**
	 * get_list_problem.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_list_problem() {
		$problem = ( isset( $_GET['wpfactory_wc_ean_check'] ) ? sanitize_key( wp_unslash( $_GET['wpfactory_wc_ean_check'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return ( array_key_exists( $problem, $this->get_problems() ) ? $problem : '' );
	}

	/**
	 * filter_products_list.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function filter_products_list( $query ) {
		if ( ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) || '' === ( $problem = $this->get_list_problem() ) ) {
			return;
		}
		$report = $this->get_report();
		$ids    = array();
		foreach ( $report['problems'][ $problem ] as $id => $parent ) {
			$ids[] = ( $parent ? $parent : $id );
		}
		$ids = array_unique( $ids );
		if ( $query->get( 'post__in' ) ) {
			$ids = array_intersect( $ids, $query->get( 'post__in' ) );
		}
		$query->set( 'post__in', ( $ids ? array_values( $ids ) : array( 0 ) ) );
	}

	/**
	 * products_list_notice.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function products_list_notice() {
		$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : false );
		if ( ! $screen || 'edit-product' !== $screen->id || '' === ( $problem = $this->get_list_problem() ) ) {
			return;
		}
		$problems = $this->get_problems();
		echo '<div class="notice notice-info"><p>' .
			sprintf(
				/* Translators: %s: Problem, e.g., "Invalid code". */
				esc_html__( 'Products from the code check: %s.', 'ean-for-woocommerce' ),
				'<strong>' . esc_html( $problems[ $problem ] ) . '</strong>'
			) .
			' <a href="' . esc_url( admin_url( 'edit.php?post_type=product' ) ) . '">' . esc_html__( 'Show all products', 'ean-for-woocommerce' ) . '</a>' .
		'</p></div>';
	}

}

endif;

return new WPFactory_WC_EAN_Code_Check();
