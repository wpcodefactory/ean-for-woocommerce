<?php
/**
 * EAN for WooCommerce - Search Class
 *
 * @version 5.5.6
 * @since   2.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Search' ) ) :

class WPFactory_WC_EAN_Search {

	/**
	 * flatsome_theme_mod_search_by_sku.
	 *
	 * @version 4.8.7
	 */
	public $flatsome_theme_mod_search_by_sku;

	/**
	 * Constructor.
	 *
	 * @version 4.7.6
	 * @since   2.0.0
	 *
	 * @todo    (dev) [!] replace `( ! is_admin() )` with `( ! is_admin() || wp_doing_ajax() )` (similar in "extra fields")?
	 * @todo    (dev) Flatsome to `class-wpfactory-wc-ean-compatibility.php`?
	 * @todo    (dev) remove `! is_admin()` and `is_admin()`?
	 * @todo    (dev) `alg_wc_ean_frontend_search_ajax_flatsome`: better solution?
	 * @todo    (dev) search by EAN in "New Order"?
	 * @todo    (dev) make `alg_wc_ean_backend_search_ajax` independent from `alg_wc_ean_backend_search`?
	 * @todo    (dev) make `alg_wc_ean_frontend_search_ajax_flatsome` independent from `alg_wc_ean_frontend_search`?
	 */
	function __construct() {

		if ( ! is_admin() ) {

			// Frontend
			if ( 'yes' === get_option( 'alg_wc_ean_frontend_search', 'yes' ) ) {
				add_action( 'pre_get_posts', array( $this, 'search' ) );
			}

		} else {

			// Backend
			if ( 'yes' === get_option( 'alg_wc_ean_backend_search', 'yes' ) ) {
				add_action( 'pre_get_posts', array( $this, 'search_backend' ) );
				if ( 'yes' === get_option( 'alg_wc_ean_backend_search_ajax', 'yes' ) ) {
					add_filter( 'woocommerce_json_search_found_products', array( $this, 'json_search_found_products' ) );
				}
			}

		}

		// Orders
		if ( is_admin() && 'yes' === get_option( 'alg_wc_ean_backend_order_search', WPFactory_WC_EAN::get_new_store_default() ) ) {
			add_filter( 'woocommerce_hpos_admin_search_filters', array( $this, 'add_order_search_filter' ) );
			add_filter( 'woocommerce_hpos_generate_where_for_search_filter', array( $this, 'order_search_filter_where' ), 10, 3 );
			add_filter( 'woocommerce_orders_table_query_clauses', array( $this, 'order_search_clauses' ), 10, 2 );
			add_filter( 'woocommerce_shop_order_search_results', array( $this, 'order_search_results' ), 10, 2 );
		}

		// "Flatsome" theme
		if ( 'yes' === get_option( 'alg_wc_ean_frontend_search', 'yes' ) && 'yes' === get_option( 'alg_wc_ean_frontend_search_ajax_flatsome', 'no' ) ) {
			add_filter( 'theme_mod_search_by_sku',       array( $this, 'flatsome_search_ajax_mod' ),  PHP_INT_MAX );
			add_filter( 'flatsome_ajax_search_function', array( $this, 'flatsome_search_ajax_func' ), PHP_INT_MAX, 4 );
		}

	}

	/**
	 * get_order_ids_by_ean.
	 *
	 * Orders with the code saved in an item, and orders with a product that has the code now.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_order_ids_by_ean( $ean ) {
		global $wpdb;
		$ean = trim( (string) $ean );
		if ( '' === $ean ) {
			return array();
		}
		$key         = wpfactory_wc_ean()->core->ean_key;
		$where       = $wpdb->prepare( '( meta.meta_key = %s AND meta.meta_value = %s )', $key, $ean );
		$product_ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 100", $key, $ean ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $product_ids ) {
			$where .= " OR ( meta.meta_key IN ( '_product_id', '_variation_id' ) AND meta.meta_value IN ( '" . implode( "', '", $product_ids ) . "' ) )";
		}
		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				"SELECT DISTINCT items.order_id
				FROM {$wpdb->prefix}woocommerce_order_items AS items
				INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS meta ON meta.order_item_id = items.order_item_id
				WHERE {$where}
				ORDER BY items.order_id DESC
				LIMIT 5000" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			)
		);
	}

	/**
	 * add_order_search_filter.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function add_order_search_filter( $filters ) {
		$filters['wpfactory_wc_ean'] = get_option( 'alg_wc_ean_title', __( 'EAN', 'ean-for-woocommerce' ) );
		return $filters;
	}

	/**
	 * order_search_filter_where.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function order_search_filter_where( $where, $search_term, $search_filter ) {
		if ( 'wpfactory_wc_ean' !== $search_filter ) {
			return $where;
		}
		global $wpdb;
		$order_ids = $this->get_order_ids_by_ean( $search_term );
		return ( $order_ids ? "`{$wpdb->prefix}wc_orders`.id IN ( " . implode( ', ', $order_ids ) . ' )' : '1 = 0' );
	}

	/**
	 * order_search_clauses.
	 *
	 * Adds the orders to the "All" search. WooCommerce has no filter for it, so they are added next to its email condition.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function order_search_clauses( $clauses, $query ) {
		global $wpdb;
		$search_term = (string) $query->get( 's' );
		if (
			'' === $search_term || empty( $clauses['where'] ) ||
			! in_array( (string) $query->get( 'search_filter' ), array( '', 'all' ), true )
		) {
			return $clauses;
		}
		$condition = $wpdb->prepare( "`{$wpdb->prefix}wc_orders`.billing_email LIKE %s", $wpdb->esc_like( $search_term ) . '%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( false === strpos( $clauses['where'], $condition ) || ! ( $order_ids = $this->get_order_ids_by_ean( $search_term ) ) ) {
			return $clauses;
		}
		$clauses['where'] = str_replace(
			$condition,
			$condition . " OR `{$wpdb->prefix}wc_orders`.id IN ( " . implode( ', ', $order_ids ) . ' )',
			$clauses['where']
		);
		return $clauses;
	}

	/**
	 * order_search_results.
	 *
	 * Orders in the old storage.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function order_search_results( $order_ids, $search_term ) {
		return array_unique( array_merge( (array) $order_ids, $this->get_order_ids_by_ean( $search_term ) ) );
	}

	/**
	 * flatsome_search_ajax_mod.
	 *
	 * @version 2.1.0
	 * @since   2.1.0
	 */
	function flatsome_search_ajax_mod( $value ) {
		$this->flatsome_theme_mod_search_by_sku = $value;
		return 1;
	}

	/**
	 * flatsome_search_ajax.
	 *
	 * @version 5.5.6
	 * @since   2.1.0
	 */
	function flatsome_search_ajax( $search_query, $args, $defaults ) {
		if ( ! $this->flatsome_theme_mod_search_by_sku ) {
			$args['meta_query'][0]['key']     = wpfactory_wc_ean()->core->ean_key;
			$args['meta_query'][0]['compare'] = 'LIKE';
		} else {
			$args['meta_query'][] = array(
				'key'     => wpfactory_wc_ean()->core->ean_key,
				'value'   => $args['meta_query'][0]['value'],
				'compare' => 'LIKE',
			);
			$args['meta_query']['relation'] = 'OR';
		}
		return get_posts( $args );
	}

	/**
	 * flatsome_search_ajax_func.
	 *
	 * @version 5.5.6
	 * @since   2.1.0
	 */
	function flatsome_search_ajax_func( $func, $search_query, $args, $defaults ) {
		return ( ! empty( $args['meta_query'][0]['key'] ) && '_sku' === $args['meta_query'][0]['key'] ? 'wpfactory_wc_ean_flatsome_search_ajax' : $func );
	}

	/**
	 * search_backend.
	 *
	 * @version 5.5.6
	 * @since   1.0.0
	 */
	function search_backend( $query ) {
		self::_search_backend( $query, wpfactory_wc_ean()->core->ean_key, $this );
	}

	/**
	 * _search_backend.
	 *
	 * @version 5.5.5
	 * @since   4.7.6
	 *
	 * @todo    (dev) rewrite?
	 */
	static function _search_backend( $query, $key, $obj ) {

		if (
			$query->is_main_query() &&
			isset( $query->query['post_type'] ) && in_array( 'product', (array) $query->query['post_type'] ) &&
			apply_filters( 'alg_wc_ean_search_backend', true, $query, $key )
		) {

			// Check search term
			$search_term = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( empty( $search_term ) ) {
				return;
			}

			// Clone query, etc.
			$new_query = clone( $query );
			$new_query->query_vars['s'] = '';
			$old_product_in = $query->query_vars['post__in'];

			// Unset `post__in`
			unset( $new_query->query['post__in'] );
			unset( $new_query->query_vars['post__in'] );

			// Set `meta_query`
			$new_meta_query = array(
				'key'     => $key,
				'value'   => $search_term,
				'compare' => 'LIKE',
			);
			$old_meta_query = ( isset( $query->query_vars['meta_query'] ) ? $query->query_vars['meta_query'] : false );
			if ( ! empty( $old_meta_query ) ) {
				$meta_query = $old_meta_query;
				array_push( $meta_query, array( 'relation' => 'OR' ) );
				array_push( $meta_query, $new_meta_query );
			} else {
				$meta_query = array( $new_meta_query );
			}
			$new_query->set( 'meta_query', $meta_query );

			// Set `post_status` and `posts_per_page`
			$new_query->set( 'post_status', 'any' );
			$new_query->set( 'posts_per_page', -1 );

			// Remove action
			remove_action( 'pre_get_posts', array( $obj, 'search_backend' ) );

			// Search for products
			$new_query->set( 'fields', 'ids' );
			$result  = get_posts( $new_query->query_vars );
			$new_ids = $old_product_in;
			if ( $result ) {
				$new_ids = array_merge( $new_ids, $result );
			}

			// Search for variation
			$new_query->set( 'post_type', 'product_variation' );
			$new_query->set( 'fields', 'id=>parent' );
			$result = get_posts( $new_query->query_vars );
			if ( $result ) {
				$new_ids = array_merge( $new_ids, $result );
			}

			// Set `post__in`
			$query->set( 'post__in', array_values( array_unique( $new_ids ) ) );

		}

	}

	/**
	 * json_search_found_products.
	 *
	 * @version 5.5.6
	 * @since   1.0.2
	 *
	 * @todo    (dev) customizable `meta_compare` (can be e.g., `=`)
	 * @todo    (dev) append product_id to the title
	 */
	function json_search_found_products( $products ) {

		if ( isset( $_REQUEST['term'] ) && '' !== $_REQUEST['term'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended

			// Key
			$key = wpfactory_wc_ean()->core->ean_key;

			// Get products
			$found_products = wc_get_products( array(
				'type'         => array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) ),
				'limit'        => -1,
				'meta_key'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'   => wc_clean( wp_unslash( $_REQUEST['term'] ) ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended
				'meta_compare' => 'LIKE',
				'return'       => 'ids',
			) );

			// Products loop
			foreach ( $found_products as $product_id ) {
				$ean = sprintf(
					/* Translators: %s: EAN. */
					__( 'EAN: %s', 'ean-for-woocommerce' ),
					get_post_meta( $product_id, $key, true )
				);
				$products[ $product_id ] = get_the_title( $product_id ) . ' (' . $ean . ')';
			}

		}

		return $products;
	}

	/**
	 * search.
	 *
	 * @version 5.5.6
	 * @since   1.0.0
	 */
	function search( $wp_query ) {
		self::_search_frontend( $wp_query, wpfactory_wc_ean()->core->ean_key );
	}

	/**
	 * _search_frontend.
	 *
	 * @version 5.5.5
	 * @since   4.7.6
	 *
	 * @todo    (dev) rewrite?
	 */
	static function _search_frontend( $wp_query, $key ) {

		// Pre-check
		if (
			! isset( $wp_query->query['s'] ) || ! is_scalar( $wp_query->query['s'] ) || '' === trim( (string) $wp_query->query['s'] ) ||
			! isset( $wp_query->query['post_type'] ) || ! in_array( 'product', (array) $wp_query->query['post_type'] ) ||
			$wp_query->get( 'alg_wc_ean_names_only' ) ||
			! apply_filters( 'alg_wc_ean_search', true, $wp_query, $key )
		) {
			return;
		}

		// Get product IDs
		global $wpdb;
		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT p.ID, p.post_parent, p.post_type
				FROM {$wpdb->postmeta} AS pm
				INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s AND pm.meta_value LIKE %s",
				$key,
				'%' . $wpdb->esc_like( trim( (string) $wp_query->query['s'] ) ) . '%'
			)
		);
		if ( ! $found ) {
			return;
		}
		$ids = array();
		foreach ( $found as $post ) {
			$ids[] = (int) ( 'product_variation' === $post->post_type ? $post->post_parent : $post->ID );
		}

		// Add the products to the products that are found by name
		$ids = array_merge( $ids, (array) $wp_query->get( 'wpfactory_wc_ean_ids', array() ) );
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		$wp_query->set( 'wpfactory_wc_ean_ids', $ids );
		if ( ! has_filter( 'posts_search', array( __CLASS__, 'posts_search' ) ) ) {
			add_filter( 'posts_search', array( __CLASS__, 'posts_search' ), PHP_INT_MAX, 2 );
		}

		// Queries that do not run filters, e.g., `get_posts()`
		if ( $wp_query->get( 'suppress_filters' ) ) {
			$name_query = new WP_Query();
			$names      = $name_query->query(
				array(
					's'                      => $wp_query->query['s'],
					'post_type'              => 'product',
					'post_status'            => 'any',
					'posts_per_page'         => -1,
					'fields'                 => 'ids',
					'alg_wc_ean_names_only'  => true,
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			$post__in   = array_values( array_unique( array_merge( $ids, array_map( 'intval', $names ) ) ) );
			$old        = array_filter( (array) $wp_query->get( 'post__in' ) );
			if ( ! empty( $old ) ) {
				$post__in = array_values( array_intersect( $post__in, array_map( 'intval', $old ) ) );
			}
			unset( $wp_query->query['s'] );
			unset( $wp_query->query_vars['s'] );
			$wp_query->query['post__in'] = ( ! empty( $post__in ) ? $post__in : array( 0 ) );
			$wp_query->set( 'post__in', $wp_query->query['post__in'] );
		}

	}

	/**
	 * posts_search.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	static function posts_search( $search, $wp_query ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', (array) $wp_query->get( 'wpfactory_wc_ean_ids', array() ) ) );
		if ( empty( $ids ) || '' === trim( (string) $search ) ) {
			return $search;
		}
		return " AND ( ( 1=1 {$search} ) OR {$wpdb->posts}.ID IN (" . implode( ',', $ids ) . ') ) ';
	}

}

endif;

if ( ! function_exists( 'wpfactory_wc_ean_flatsome_search_ajax' ) ) {
	/**
	 * wpfactory_wc_ean_flatsome_search_ajax.
	 *
	 * @version 5.5.6
	 * @since   2.1.0
	 */
	function wpfactory_wc_ean_flatsome_search_ajax( $search_query, $args, $defaults ) {
		return wpfactory_wc_ean()->core->search->flatsome_search_ajax( $search_query, $args, $defaults );
	}
}

return new WPFactory_WC_EAN_Search();
