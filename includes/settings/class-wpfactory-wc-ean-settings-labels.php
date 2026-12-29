<?php
/**
 * EAN for WooCommerce - WooCommerce Labels Section Settings
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Settings_Labels' ) ) :

class WPFactory_WC_EAN_Settings_Labels extends WPFactory_WC_EAN_Settings_Section {

	/**
	 * Constructor.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function __construct() {
		$this->id   = 'labels';
		$this->desc = __( 'Labels', 'ean-for-woocommerce' );
		parent::__construct();
	}

	/**
	 * get_settings.
	 *
	 * The settings are in the Pro version. Here they are only shown, i.e., they are disabled and never saved.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_settings() {
		$locked = array(
			'is_option'         => false,
			'custom_attributes' => array( 'disabled' => 'disabled' ),
		);
		return apply_filters( 'alg_wc_ean_labels_section_settings', array(
			array(
				'title'    => __( 'Print Labels', 'ean-for-woocommerce' ),
				'desc'     => __( 'Print barcode labels for products or for a whole order, on label sheets or on a label printer. You see the label before you print it.', 'ean-for-woocommerce' ),
				'type'     => 'title',
				'id'       => 'alg_wc_ean_label_design_options',
			),
			array_merge( $locked, array(
				'title'    => __( 'Paper', 'ean-for-woocommerce' ),
				'id'       => 'wpfean_locked_paper',
				'default'  => 'avery',
				'type'     => 'select',
				'options'  => array(
					'avery' => __( 'Avery sheets, A4 paper, Dymo and Zebra rolls, or your own size', 'ean-for-woocommerce' ),
				),
			) ),
			array_merge( $locked, array(
				'title'    => __( 'On the label', 'ean-for-woocommerce' ),
				'id'       => 'wpfean_locked_contents',
				'default'  => 'all',
				'type'     => 'select',
				'options'  => array(
					'all' => __( 'Product name, variation, SKU, price, shop name, barcode or QR code', 'ean-for-woocommerce' ),
				),
			) ),
			array_merge( $locked, array(
				'title'    => __( '"Print labels" in lists and orders', 'ean-for-woocommerce' ),
				'desc'     => __( 'Enable', 'ean-for-woocommerce' ),
				'desc_tip' => $this->pro_msg(),
				'id'       => 'wpfean_locked_buttons',
				'default'  => 'no',
				'type'     => 'checkbox',
			) ),
			array(
				'type'     => 'sectionend',
				'id'       => 'alg_wc_ean_label_design_options',
			),
		) );
	}

}

endif;

return new WPFactory_WC_EAN_Settings_Labels();
