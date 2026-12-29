<?php
/**
 * EAN for WooCommerce - WooCommerce GTIN Section Settings
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Settings_GTIN' ) ) :

class WPFactory_WC_EAN_Settings_GTIN extends WPFactory_WC_EAN_Settings_Section {

	/**
	 * Constructor.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function __construct() {
		$this->id   = 'gtin';
		$this->desc = __( 'WooCommerce GTIN', 'ean-for-woocommerce' );
		parent::__construct();
	}

	/**
	 * get_settings.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_settings() {
		$is_supported = wpfactory_wc_ean()->core->gtin->is_supported();
		$disabled     = ( $is_supported ? array() : array( 'disabled' => 'disabled' ) );
		return array(
			array(
				'title'             => __( 'WooCommerce GTIN', 'ean-for-woocommerce' ),
				'desc'              => (
					__( 'WooCommerce has its own field for the same code: "GTIN, UPC, EAN, or ISBN" on the Inventory tab of a product. Google, marketplaces and feed plugins read that field.', 'ean-for-woocommerce' ) .
					( $is_supported ? '' : ' <strong>' . __( 'It needs WooCommerce 9.2 or newer, and a "Meta key" in Advanced that is not the WooCommerce field.', 'ean-for-woocommerce' ) . '</strong>' )
				),
				'type'              => 'title',
				'id'                => 'alg_wc_ean_gtin_options',
			),
			array(
				'title'             => __( 'Keep both the same', 'ean-for-woocommerce' ),
				'desc'              => __( 'Enable', 'ean-for-woocommerce' ),
				'desc_tip'          => __( 'When a code changes in one field, it is copied to the other one. This also works for imports and the REST API. Codes that are already saved do not change until you edit them.', 'ean-for-woocommerce' ),
				'id'                => 'alg_wc_ean_gtin_sync',
				'default'           => WPFactory_WC_EAN::get_new_store_default(),
				'type'              => 'checkbox',
				'custom_attributes' => $disabled,
			),
			array(
				'title'             => __( 'If both fields change', 'ean-for-woocommerce' ),
				'desc_tip'          => __( 'Used when both fields get a different code at the same time.', 'ean-for-woocommerce' ),
				'id'                => 'alg_wc_ean_gtin_sync_main',
				'default'           => 'ean',
				'type'              => 'select',
				'class'             => 'chosen_select',
				'options'           => array(
					'ean'  => __( 'Use the EAN field of this plugin', 'ean-for-woocommerce' ),
					'gtin' => __( 'Use the WooCommerce GTIN field', 'ean-for-woocommerce' ),
				),
				'custom_attributes' => $disabled,
			),
			array(
				'type'              => 'sectionend',
				'id'                => 'alg_wc_ean_gtin_options',
			),
		);
	}

}

endif;

return new WPFactory_WC_EAN_Settings_GTIN();
