<?php
/**
 * EAN for WooCommerce - Settings
 *
 * @version 5.5.6
 * @since   1.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Settings' ) ) :

class WPFactory_WC_EAN_Settings extends WC_Settings_Page {

	/**
	 * Constructor.
	 *
	 * @version 5.5.6
	 * @since   1.0.0
	 */
	function __construct() {

		$this->id    = 'wpfactory_wc_ean';
		$this->label = apply_filters(
			'alg_wc_ean_settings_page_label',
			__( 'EAN', 'ean-for-woocommerce' )
		);
		parent::__construct();

		// Sections
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-section.php';

		// Sections: EAN
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-general.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-gtin.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-code-check.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-tools.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-order-tools.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-compatibility.php';

		// Sections: Barcodes
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-barcodes.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-barcodes-compatibility.php';
		new WPFactory_WC_EAN_Settings_Barcodes( '1d' );
		new WPFactory_WC_EAN_Settings_Barcodes_Compatibility( '1d' );
		new WPFactory_WC_EAN_Settings_Barcodes( '2d' );
		new WPFactory_WC_EAN_Settings_Barcodes_Compatibility( '2d' );

		// Sections: Labels
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-labels.php';

		// Sections: Print
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-print.php';
		if (
			'yes' === get_option( 'alg_wc_ean_print_products_list_section', 'no' ) &&
			'yes' === get_option( 'alg_wc_ean_print_barcodes_to_pdf', 'no' )
		) {
			require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-print-products.php';
		}

		// Sections: Advanced
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-advanced.php';

		// Sections: Extra fields
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-extra-fields.php';
		require_once plugin_dir_path( __FILE__ ) . 'class-wpfactory-wc-ean-settings-extra-field.php';
		for ( $i = 1; $i <= get_option( 'alg_wc_ean_extra_fields_num_total', 0 ); $i++ ) {
			new WPFactory_WC_EAN_Settings_Extra_Field( $i );
		}

		// Custom fields
		add_action(
			'woocommerce_admin_field_' . 'wpfactory_wc_ean_file',
			array( $this, 'wpfactory_wc_ean_file' )
		);
		add_action(
			'woocommerce_admin_field_' . 'wpfactory_wc_ean_html',
			array( $this, 'output_html_field' )
		);

		// Header and styles
		add_action( 'all_admin_notices', array( $this, 'output_header' ), 0 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

	}

	/**
	 * is_plugin_tab.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_plugin_tab() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		return (
			isset( $_GET['page'], $_GET['tab'] ) &&
			'wc-settings' === sanitize_text_field( wp_unslash( $_GET['page'] ) ) &&
			$this->id === sanitize_text_field( wp_unslash( $_GET['tab'] ) )
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * enqueue_admin_scripts.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function enqueue_admin_scripts() {
		if ( ! $this->is_plugin_tab() ) {
			return;
		}
		$min = ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min' );
		$url = wpfactory_wc_ean()->plugin_url() . '/assets/';
		$dir = wpfactory_wc_ean()->plugin_path() . '/assets/';
		$css = 'css/wpfactory-wc-ean-admin' . $min . '.css';
		$js  = 'js/wpfactory-wc-ean-admin' . $min . '.js';

		// File time: caches must not serve an older file
		wp_enqueue_style( 'wpfactory-wc-ean-admin', $url . $css, array(), wpfactory_wc_ean()->version . '.' . filemtime( $dir . $css ) );
		wp_enqueue_script( 'wpfactory-wc-ean-admin', $url . $js, array( 'jquery' ), wpfactory_wc_ean()->version . '.' . filemtime( $dir . $js ), true );
		wp_localize_script( 'wpfactory-wc-ean-admin', 'wpfactoryWCEANAdmin', WPFactory_WC_EAN_Tool_Runner::get_script_data() );
	}

	/**
	 * output_header.
	 *
	 * The bar at the top of the settings: logo, name, version, links and sections.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_header() {
		if ( ! $this->is_plugin_tab() ) {
			return;
		}
		global $current_section;

		$this->remove_library_title();

		$groups  = $this->get_section_groups( $this->get_sections() );
		$current = array();
		foreach ( $groups as $group ) {
			if ( isset( $group['sections'][ (string) $current_section ] ) ) {
				$current = $group;
			}
		}
		?>
		<?php // The second class is for the scroll script of the WPFactory admin menu library. ?>
		<div class="wpfean-header wpfam-woocommerce-layout__header">
			<div class="wpfean-header__top">
				<img src="<?php echo esc_url( wpfactory_wc_ean()->plugin_url() . '/assets/images/icon.svg' ); ?>" alt="" width="40" height="40">
				<div class="wpfean-header__name">
					<h1><?php esc_html_e( 'EAN Barcode Generator for WooCommerce', 'ean-for-woocommerce' ); ?></h1>
					<span>
						<?php
						/* Translators: %s: Version number. */
						echo esc_html( sprintf( __( 'Version %s', 'ean-for-woocommerce' ), wpfactory_wc_ean()->version ) );
						?>
					</span>
				</div>
				<div class="wpfean-header__links">
					<a href="https://wpfactory.com/docs/ean-barcodes-woocommerce/" target="_blank"><?php esc_html_e( 'Documentation', 'ean-for-woocommerce' ); ?></a>
					<a href="https://wpfactory.com/contact-us/" target="_blank"><?php esc_html_e( 'Support', 'ean-for-woocommerce' ); ?></a>
				</div>
			</div>
			<nav class="wpfean-header__tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'ean-for-woocommerce' ); ?>">
				<?php foreach ( $groups as $group ) : ?>
					<a href="<?php echo esc_url( $this->get_section_url( key( $group['sections'] ) ) ); ?>"<?php echo ( $group === $current ? ' class="current" aria-current="' . ( count( $group['sections'] ) > 1 ? 'true' : 'page' ) . '"' : '' ); ?>><?php echo esc_html( $group['title'] ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( $current && count( $current['sections'] ) > 1 ) : ?>
				<nav class="wpfean-header__subtabs" aria-label="<?php echo esc_attr( $current['title'] ); ?>">
					<?php foreach ( $current['sections'] as $id => $label ) : ?>
						<a href="<?php echo esc_url( $this->get_section_url( $id ) ); ?>"<?php echo ( (string) $id === (string) $current_section ? ' class="current" aria-current="page"' : '' ); ?>><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * get_section_url.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_section_url( $id ) {
		return admin_url( 'admin.php?page=wc-settings&tab=' . $this->id . '&section=' . sanitize_title( $id ) );
	}

	/**
	 * get_section_groups.
	 *
	 * The tabs in the header. A section that is not in a group gets its own tab.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_section_groups( $sections ) {
		$titles         = array(
			'ean'      => __( 'EAN', 'ean-for-woocommerce' ),
			'tools'    => __( 'Tools', 'ean-for-woocommerce' ),
			'barcodes' => __( 'Barcodes', 'ean-for-woocommerce' ),
			'print'    => __( 'Print', 'ean-for-woocommerce' ),
			'extra'    => __( 'Extra Fields', 'ean-for-woocommerce' ),
		);
		$section_groups = apply_filters(
			'alg_wc_ean_section_groups',
			array(
				''                          => 'ean',
				'gtin'                      => 'ean',
				'compatibility'             => 'ean',
				'tools'                     => 'tools',
				'order_tools'               => 'tools',
				'code_check'                => 'tools',
				'barcodes'                  => 'barcodes',
				'barcodes_compatibility'    => 'barcodes',
				'barcodes_2d'               => 'barcodes',
				'barcodes_2d_compatibility' => 'barcodes',
				'labels'                    => 'print',
				'print'                     => 'print',
				'print_products'            => 'print',
			)
		);

		$groups = array();
		foreach ( $sections as $id => $label ) {
			$group = ( isset( $section_groups[ $id ], $titles[ $section_groups[ $id ] ] ) ? $section_groups[ $id ] : ( 0 === strpos( $id, 'extra_field' ) ? 'extra' : '' ) );
			$key   = ( '' !== $group ? 'group_' . $group : 'section_' . $id );
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'title'    => ( '' !== $group ? $titles[ $group ] : $label ),
					'sections' => array(),
				);
			}
			$groups[ $key ]['sections'][ $id ] = $label;
		}
		// Advanced is the last one
		if ( isset( $groups['section_advanced'] ) ) {
			$advanced = $groups['section_advanced'];
			unset( $groups['section_advanced'] );
			$groups['section_advanced'] = $advanced;
		}

		return $groups;
	}

	/**
	 * remove_library_title.
	 *
	 * Removes the logo and title that the WPFactory admin menu library prints. For the plugin's settings tab only.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function remove_library_title() {
		global $wp_filter;
		if ( empty( $wp_filter['all_admin_notices'] ) ) {
			return;
		}
		foreach ( $wp_filter['all_admin_notices']->callbacks as $priority => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				$function = $callback['function'];
				if (
					is_array( $function ) &&
					is_a( $function[0], 'WPFactory\\WPFactory_Admin_Menu\\WC_Settings_Menu_Item_Swapper' ) &&
					'add_page_title' === $function[1]
				) {
					remove_action( 'all_admin_notices', $function, $priority );
				}
			}
		}
	}

	/**
	 * output_sections.
	 *
	 * The sections are tabs in the header, see `output_header()`.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_sections() {}

	/**
	 * output_html_field.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_html_field( $value ) {
		echo $value['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * get_cards.
	 *
	 * Long sections are split into cards: a new card starts before the field with the given ID. The fields are not changed.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_cards( $section ) {
		switch ( $section ) {
			case '':
				return array(
					'alg_wc_ean_backend_position'                    => __( 'Product page in the admin', 'ean-for-woocommerce' ),
					'alg_wc_ean_backend_search'                      => __( 'Products list in the admin', 'ean-for-woocommerce' ),
					'alg_wc_ean_frontend'                            => __( 'Shop pages', 'ean-for-woocommerce' ),
					'alg_wc_ean_frontend_cart'                       => __( 'Cart and checkout', 'ean-for-woocommerce' ),
					'alg_wc_ean_frontend_search'                     => __( 'Shop search', 'ean-for-woocommerce' ),
					'alg_wc_ean_frontend_product_structured_data'    => __( 'Google and other search engines', 'ean-for-woocommerce' ),
				);
			case 'tools':
				return array(
					'alg_wc_ean_tool_product[copy_sku]'              => __( 'Copy to EAN', 'ean-for-woocommerce' ),
					'alg_wc_ean_tool_product[assign_list]'           => __( 'Assign from a list', 'ean-for-woocommerce' ),
					'alg_wc_ean_tool_delete_product_meta'            => __( 'Delete', 'ean-for-woocommerce' ),
					'alg_wc_ean_tool_product[copy_to_sku]'           => __( 'Copy EAN to other fields', 'ean-for-woocommerce' ),
					'alg_wc_ean_tool_product[get_stats]'             => __( 'All product tools', 'ean-for-woocommerce' ),
				);
			case 'print':
				return array(
					'alg_wc_ean_print_barcodes_to_pdf_settings[cell_width]'  => __( 'Label', 'ean-for-woocommerce' ),
					'alg_wc_ean_print_barcodes_to_pdf_settings[margin_top]'  => __( 'Page margins', 'ean-for-woocommerce' ),
					'alg_wc_ean_print_barcodes_to_pdf_settings[font_family]' => __( 'Text on the label', 'ean-for-woocommerce' ),
				);
		}
		return array();
	}

	/**
	 * is_run_box.
	 *
	 * Checkboxes that run something once. They are not drawn as switches.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_run_box( $id ) {
		return (
			0 === strpos( $id, 'alg_wc_ean_tool_product[' ) ||
			0 === strpos( $id, $this->id ) ||
			in_array(
				$id,
				array(
					'alg_wc_ean_tool_delete_product_meta',
					'alg_wc_ean_tool_orders_add',
					'alg_wc_ean_tool_orders_delete',
					'alg_wc_ean_export_settings',
					'alg_wc_ean_reset_settings',
					'alg_wc_ean_print_barcodes_to_pdf_tool',
				),
				true
			)
		);
	}

	/**
	 * is_pro_section.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function is_pro_section( $section ) {
		return ( 0 === strpos( $section, 'barcodes' ) || 0 === strpos( $section, 'extra_field' ) || in_array( $section, array( 'print', 'labels' ), true ) );
	}

	/**
	 * output.
	 *
	 * Each settings section is printed as a card. The settings themselves are not changed.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output() {
		global $current_section;

		$this->output_saved_message();

		$section  = (string) $current_section;
		$cards    = $this->get_cards( $section );
		$pro_box  = apply_filters( 'alg_wc_ean_settings', $this->get_pro_box_html() );
		$is_pro   = ( '' !== $pro_box && $this->is_pro_section( $section ) );
		$fields   = array();
		$html     = function ( $code ) {
			return array(
				'type' => 'wpfactory_wc_ean_html',
				'html' => $code,
			);
		};
		foreach ( $this->get_settings() as $field ) {
			$id = ( isset( $field['id'] ) ? $field['id'] : '' );
			if ( isset( $cards[ $id ] ) && ! in_array( $field['type'], array( 'title', 'sectionend' ), true ) ) {
				$fields[] = $html( '</table></div><div class="wpfean-card"><h2>' . esc_html( $cards[ $id ] ) . '</h2><table class="form-table">' );
			}
			if ( 'title' === $field['type'] ) {
				if ( $is_pro ) {
					// The first card of a section that works in Pro only
					$fields[] = $html(
						'<div class="wpfean-card is-pro"><div class="wpfean-pro-head">' .
							'<h2>' . esc_html( isset( $field['title'] ) ? $field['title'] : '' ) . ' <span class="wpfean-pro-badge">' . esc_html__( 'Pro', 'ean-for-woocommerce' ) . '</span></h2>' .
							'<a class="button button-primary" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' . esc_html__( 'Unlock with Pro', 'ean-for-woocommerce' ) . '</a>' .
						'</div>'
					);
					$field['title'] = '';
					$is_pro         = false;
				} else {
					$fields[] = $html( '<div class="wpfean-card">' );
				}
			}
			if ( 'checkbox' === $field['type'] && $this->is_run_box( $id ) ) {
				$field['class'] = trim( ( isset( $field['class'] ) ? $field['class'] : '' ) . ' wpfean-run' );
			}
			$fields[] = $field;
			if ( 'sectionend' === $field['type'] ) {
				$fields[] = $html( '</div>' );
			}
		}

		echo '<div class="wpfean' . ( '' !== $pro_box ? ' has-pro-box' : '' ) . '">';
		echo wp_kses_post( $pro_box );
		echo '<div class="wpfean-main">';
		do_action( 'alg_wc_ean_settings_before_cards', $section );
		WC_Admin_Settings::output_fields( $fields );
		do_action( 'alg_wc_ean_settings_after_cards', $section );
		echo '</div></div>';
	}

	/**
	 * get_pro_url.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_pro_url() {
		return 'https://wpfactory.com/item/ean-for-woocommerce/';
	}

	/**
	 * get_pro_box_html.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_pro_box_html() {
		$features = array(
			__( 'Barcodes and QR codes in the shop, emails and admin', 'ean-for-woocommerce' ),
			__( 'Labels for Avery sheets, A4 paper, Dymo and Zebra rolls', 'ean-for-woocommerce' ),
			__( 'See the label before you print it', 'ean-for-woocommerce' ),
			__( 'Print the labels of an order in one click', 'ean-for-woocommerce' ),
			__( 'Barcodes in PDF invoices and packing slips', 'ean-for-woocommerce' ),
			__( 'Extra code fields, for example MPN or ASIN', 'ean-for-woocommerce' ),
		);
		return '<div class="wpfean-card wpfean-pro-box">' .
			'<h2>' . esc_html__( 'Do more with Pro', 'ean-for-woocommerce' ) . '</h2>' .
			'<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $features ) ) . '</li></ul>' .
			'<a class="button button-primary" target="_blank" href="' . esc_url( $this->get_pro_url() ) . '">' . esc_html__( 'Get the Pro version', 'ean-for-woocommerce' ) . '</a>' .
		'</div>';
	}

	/**
	 * wpfactory_wc_ean_file.
	 *
	 * @version 5.5.6
	 * @since   3.1.0
	 *
	 * @see     https://github.com/woocommerce/woocommerce/blob/6.1.1/plugins/woocommerce/includes/admin/class-wc-admin-settings.php#L720
	 */
	function wpfactory_wc_ean_file( $value ) {

		// Custom attribute handling
		$custom_attributes = array();
		if ( ! empty( $value['custom_attributes'] ) && is_array( $value['custom_attributes'] ) ) {
			foreach ( $value['custom_attributes'] as $attribute => $attribute_value ) {
				$custom_attributes[] = esc_attr( $attribute ) . '="' . esc_attr( $attribute_value ) . '"';
			}
		}

		// Description handling
		$field_description = WC_Admin_Settings::get_field_description( $value );
		$description       = $field_description['description'];
		$tooltip_html      = $field_description['tooltip_html'];

		?><tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?> <?php echo $tooltip_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></label>
			</th>
			<td class="forminp forminp-file">
				<input
					name="<?php echo esc_attr( $value['id'] ); ?>"
					id="<?php echo esc_attr( $value['id'] ); ?>"
					type="file"
					style="<?php echo esc_attr( $value['css'] ); ?>"
					value=""
					class="<?php echo esc_attr( $value['class'] ); ?>"
					placeholder=""
					<?php echo implode( ' ', $custom_attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					/><?php echo esc_html( $value['suffix'] ); ?> <?php echo $description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * get_settings.
	 *
	 * @version 4.3.0
	 * @since   1.0.0
	 */
	function get_settings() {
		global $current_section;
		$reset_settings = ( 'print_products' === $current_section ? array() : array(
			array(
				'title'     => __( 'Reset Settings', 'ean-for-woocommerce' ),
				'type'      => 'title',
				'id'        => $this->id . '_' . $current_section . '_reset_options',
			),
			array(
				'title'     => __( 'Reset section settings', 'ean-for-woocommerce' ),
				'desc'      => '<strong>' . __( 'Reset', 'ean-for-woocommerce' ) . '</strong>',
				'desc_tip'  => __( 'Check the box and save changes to reset.', 'ean-for-woocommerce' ),
				'id'        => $this->id . '_' . $current_section . '_reset',
				'default'   => 'no',
				'type'      => 'checkbox',
			),
			array(
				'type'      => 'sectionend',
				'id'        => $this->id . '_' . $current_section . '_reset_options',
			),
		) );
		return array_merge(
			apply_filters( 'woocommerce_get_settings_' . $this->id . '_' . $current_section, array() ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$reset_settings
		);
	}

	/**
	 * maybe_reset_settings.
	 *
	 * @version 1.0.0
	 * @since   1.0.0
	 */
	function maybe_reset_settings() {
		global $current_section;
		if ( 'yes' === get_option( $this->id . '_' . $current_section . '_reset', 'no' ) ) {
			foreach ( $this->get_settings() as $value ) {
				if ( isset( $value['id'] ) ) {
					$id = explode( '[', $value['id'] );
					delete_option( $id[0] );
				}
			}
			add_action( 'admin_notices', array( $this, 'admin_notices_settings_reset_success' ), PHP_INT_MAX );
		}
	}

	/**
	 * admin_notices_settings_reset_success.
	 *
	 * @version 5.3.5
	 * @since   1.0.0
	 */
	function admin_notices_settings_reset_success() {
		echo '<div class="notice notice-success is-dismissible"><p><strong>' .
			esc_html__( 'Your settings have been reset.', 'ean-for-woocommerce' ) .
		'</strong></p></div>';
	}

	/**
	 * output_saved_message.
	 *
	 * WooCommerce loses its own message in the sections that are loaded again after saving.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_saved_message() {
		$key = 'wpfactory_wc_ean_saved_' . get_current_user_id();
		if ( get_transient( $key ) ) {
			delete_transient( $key );
			echo '<div class="updated inline"><p><strong>' . esc_html__( 'Your settings have been saved.', 'ean-for-woocommerce' ) . '</strong></p></div>';
		}
	}

	/**
	 * save.
	 *
	 * @version 4.3.0
	 * @since   1.0.0
	 *
	 * @todo    (dev) `wp_safe_redirect`: better solution?
	 */
	function save() {

		global $current_section;

		parent::save();

		$this->maybe_reset_settings();

		do_action( 'alg_wc_ean_settings_saved', $current_section );

		if (
			'print' === $current_section ||
			'advanced' === $current_section ||
			'extra_field' === substr( $current_section, 0, strlen( 'extra_field' ) )
		) {
			set_transient( 'wpfactory_wc_ean_saved_' . get_current_user_id(), 1, MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( array() ) );
			exit;
		}

	}

}

endif;

return new WPFactory_WC_EAN_Settings();
