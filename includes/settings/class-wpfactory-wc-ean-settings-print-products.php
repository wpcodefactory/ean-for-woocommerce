<?php
/**
 * EAN for WooCommerce - Print Products Section Settings
 *
 * @version 5.5.6
 * @since   4.3.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Settings_Print_Products' ) ) :

class WPFactory_WC_EAN_Settings_Print_Products extends WPFactory_WC_EAN_Settings_Section {

	/**
	 * Number of pages in the list of products.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	public $num_pages = 1;

	/**
	 * Constructor.
	 *
	 * @version 5.5.6
	 * @since   4.3.0
	 */
	function __construct() {

		$this->id   = 'print_products';
		$this->desc = __( 'Print Products', 'ean-for-woocommerce' );

		parent::__construct();

		add_action( 'admin_enqueue_scripts', array( $this, 'style' ), PHP_INT_MAX );

		add_action( 'woocommerce_settings_' . 'wpfactory_wc_ean', array( $this, 'before_table' ), 9 );
		add_action( 'woocommerce_settings_' . 'wpfactory_wc_ean', array( $this, 'after_table' ), 11 );

	}

	/**
	 * get_per_page.
	 *
	 * PHP reads at most 1,000 fields from a form by default, i.e., one long list could not be printed anyway.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_per_page() {
		return max( 1, (int) apply_filters( 'alg_wc_ean_print_products_per_page', 500 ) );
	}

	/**
	 * get_current_page.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_current_page() {
		return ( isset( $_GET['products_page'] ) ? max( 1, absint( $_GET['products_page'] ) ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * output_pages.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_pages() {
		if ( $this->num_pages < 2 ) {
			return;
		}
		$links = paginate_links( array(
			'base'    => add_query_arg( 'products_page', '%#%', admin_url( 'admin.php?page=wc-settings&tab=wpfactory_wc_ean&section=print_products' ) ),
			'format'  => '',
			'current' => $this->get_current_page(),
			'total'   => $this->num_pages,
		) );
		echo '<p class="wpfean-pages">' . wp_kses_post( $links ) . '</p>';
		echo '<p class="description">' . esc_html__( 'Each page of products is printed on its own.', 'ean-for-woocommerce' ) . '</p>';
	}

	/**
	 * print_button.
	 *
	 * @version 5.4.8
	 * @since   4.3.0
	 *
	 * @see     https://github.com/woocommerce/woocommerce/blob/6.7.0/plugins/woocommerce/includes/admin/views/html-admin-settings.php#L40
	 */
	function print_button() {
		?>
		<p class="submit">
			<button name="save" class="button-primary woocommerce-save-button" type="submit" value="<?php esc_attr_e( 'Save changes', 'ean-for-woocommerce' ); ?>"><?php esc_html_e( 'Print', 'ean-for-woocommerce' ); ?></button>
		</p>
		<?php
	}

	/**
	 * before_table.
	 *
	 * @version 4.3.0
	 * @since   4.3.0
	 */
	function before_table() {
		global $current_section;
		if ( 'print_products' === $current_section ) {
			echo '<h2>' . esc_html__( 'Print Products Tool', 'ean-for-woocommerce' ) . '</h2>';
			$this->print_button();
		}
	}

	/**
	 * after_table.
	 *
	 * @version 4.3.0
	 * @since   4.3.0
	 */
	function after_table() {
		global $current_section;
		if ( 'print_products' === $current_section ) {
			$this->print_button();
			$this->output_pages();
			$GLOBALS['hide_save_button'] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
		}
	}

	/**
	 * style.
	 *
	 * @version 5.5.6
	 * @since   4.3.0
	 */
	function style() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if (
			! isset( $screen->id ) ||
			'woocommerce_page_wc-settings' !== $screen->id ||
			! isset( $_GET['tab'], $_GET['section'] ) || // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'wpfactory_wc_ean' !== $_GET['tab'] || // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'print_products' !== $_GET['section'] // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		) {
			return;
		}

		$min = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min';
		wp_enqueue_style(
			'wpfactory-wc-ean-settings-print-products',
			wpfactory_wc_ean()->plugin_url() . '/assets/css/wpfactory-wc-ean-settings-print-products' . $min . '.css',
			array(),
			wpfactory_wc_ean()->version
		);
	}

	/**
	 * get_settings.
	 *
	 * @version 6.0.0
	 * @since   4.3.0
	 */
	function get_settings() {
		$settings = array();

		$products = wc_get_products( array(
			'limit'    => $this->get_per_page(),
			'page'     => $this->get_current_page(),
			'paginate' => true,
			'return'   => 'ids',
			'orderby'  => 'title',
			'order'    => 'ASC',
			'type'     => array_merge( array_keys( wc_get_product_types() ), array( 'variation' ) ),
		) );

		$this->num_pages = $products->max_num_pages;
		$products        = $products->products;

		$settings = array_merge( $settings, array(
			array(
				'type'     => 'title',
				'id'       => 'alg_wc_ean_print_products_list_options',
			),
		) );
		foreach ( $products as $product_id ) {
			$settings = array_merge( $settings, array(
				array(
					'title'    => sprintf( '%s (%s)',
						get_the_title( $product_id ), ( '' !== ( $sku = get_post_meta( $product_id, '_sku', true ) ) ? $sku : '#' . $product_id ) ),
					'type'     => 'number',
					'id'       => "alg_wc_ean_print_products_list[{$product_id}]",
					'default'  => '',
					'custom_attributes' => array( 'min' => 0 ),
				),
			) );
		}
		$settings = array_merge( $settings, array(
			array(
				'type'     => 'sectionend',
				'id'       => 'alg_wc_ean_print_products_list_options',
			),
		) );

		return $settings;
	}

}

endif;

return new WPFactory_WC_EAN_Settings_Print_Products();
