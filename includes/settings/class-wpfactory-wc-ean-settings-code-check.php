<?php
/**
 * EAN for WooCommerce - Code Check Section Settings
 *
 * @version 6.0.0
 * @since   6.0.0
 *
 * @author  WPFactory
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WPFactory_WC_EAN_Settings_Code_Check' ) ) :

class WPFactory_WC_EAN_Settings_Code_Check extends WPFactory_WC_EAN_Settings_Section {

	/**
	 * Constructor.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function __construct() {
		$this->id   = 'code_check';
		$this->desc = __( 'Code Check', 'ean-for-woocommerce' );
		parent::__construct();
		add_action( 'alg_wc_ean_settings_after_cards', array( $this, 'output_report' ) );
	}

	/**
	 * get_settings.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function get_settings() {
		return array(
			array(
				'title'             => __( 'Code Rules', 'ean-for-woocommerce' ),
				'type'              => 'title',
				'id'                => 'alg_wc_ean_code_rules_options',
			),
			array(
				'title'             => __( 'One code, one product', 'ean-for-woocommerce' ),
				'desc'              => __( 'Enable', 'ean-for-woocommerce' ),
				'desc_tip'          => __( 'A code that another product already uses is not saved when you edit a product. You see which product has it.', 'ean-for-woocommerce' ),
				'id'                => 'alg_wc_ean_block_duplicates',
				'default'           => WPFactory_WC_EAN::get_new_store_default(),
				'type'              => 'checkbox',
			),
			array(
				'title'             => __( 'Only valid codes for Google', 'ean-for-woocommerce' ),
				'desc'              => __( 'Enable', 'ean-for-woocommerce' ),
				'desc_tip'          => __( 'Invalid and in-store codes are left out of the product structured data, and a product never gets two different codes there.', 'ean-for-woocommerce' ),
				'id'                => 'alg_wc_ean_structured_data_only_valid',
				'default'           => WPFactory_WC_EAN::get_new_store_default(),
				'type'              => 'checkbox',
			),
			array(
				'title'             => __( 'Copied products', 'ean-for-woocommerce' ),
				'desc'              => __( 'Generate a new code', 'ean-for-woocommerce' ),
				'desc_tip'          => __( 'A copy of a product gets its own code, made with the settings in Tools > Generate.', 'ean-for-woocommerce' ),
				'id'                => 'alg_wc_ean_duplicate_product_generate',
				'default'           => 'no',
				'type'              => 'checkbox',
			),
			array(
				'type'              => 'sectionend',
				'id'                => 'alg_wc_ean_code_rules_options',
			),
		);
	}

	/**
	 * output_report.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_report( $section ) {
		if ( $this->id !== $section ) {
			return;
		}
		$check    = wpfactory_wc_ean()->core->code_check;
		$report   = $check->get_report();
		$problems = $check->get_problems();
		$help     = array(
			'missing'   => __( 'Simple products and variations without a code.', 'ean-for-woocommerce' ),
			'invalid'   => __( 'The code does not fit the type in the EAN settings, or its check digit is wrong.', 'ean-for-woocommerce' ),
			'duplicate' => __( 'Two or more products have the same code.', 'ean-for-woocommerce' ),
			'in_store'  => __( 'Codes that start with 02, 04 or 2 are for use inside one shop. Google and marketplaces do not accept them.', 'ean-for-woocommerce' ),
			'differs'   => __( 'The WooCommerce GTIN field of the product has another code.', 'ean-for-woocommerce' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$current = ( isset( $_GET['problem'] ) ? sanitize_key( wp_unslash( $_GET['problem'] ) ) : '' );
		$page    = max( 1, ( isset( $_GET['report_page'] ) ? absint( $_GET['report_page'] ) : 1 ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$url     = admin_url( 'admin.php?page=wc-settings&tab=wpfactory_wc_ean&section=' . $this->id );
		if ( ! isset( $problems[ $current ] ) ) {
			$current = key( array_filter( $report['problems'] ) );
		}
		?>
		<div class="wpfean-card" id="wpfean-report">
			<h2><?php esc_html_e( 'Code Check', 'ean-for-woocommerce' ); ?></h2>
			<div class="wpfean-body">
				<p>
					<?php
					/* Translators: %s: Number of products. */
					echo esc_html( sprintf( _n( '%s product or variation checked. Nothing is changed.', '%s products and variations checked. Nothing is changed.', $report['total'], 'ean-for-woocommerce' ), number_format_i18n( $report['total'] ) ) );
					?>
				</p>
				<div class="wpfean-tiles">
					<?php foreach ( $problems as $id => $title ) : ?>
						<a href="<?php echo esc_url( add_query_arg( 'problem', $id, $url ) . '#wpfean-report' ); ?>"<?php echo ( $id === $current ? ' class="current" aria-current="true"' : '' ); ?>>
							<strong><?php echo esc_html( number_format_i18n( count( $report['problems'][ $id ] ) ) ); ?></strong>
							<?php echo esc_html( $title ); ?>
						</a>
					<?php endforeach; ?>
				</div>
				<?php if ( ! $current ) : ?>
					<p><?php esc_html_e( 'All codes are fine.', 'ean-for-woocommerce' ); ?></p>
				<?php else : ?>
					<p><?php echo esc_html( $help[ $current ] ); ?></p>
				<?php endif; ?>
			</div>
			<?php
			if ( $current && $report['problems'][ $current ] ) {
				$this->output_table( array_keys( $report['problems'][ $current ] ), $page, $current, add_query_arg( 'problem', $current, $url ) );
			}
			?>
		</div>
		<?php
	}

	/**
	 * output_table.
	 *
	 * @version 6.0.0
	 * @since   6.0.0
	 */
	function output_table( $ids, $page, $problem, $url ) {
		$per_page = 50;
		$pages    = (int) ceil( count( $ids ) / $per_page );
		$page     = min( $page, $pages );
		$gtin     = ( 'differs' === $problem );
		?>
		<table class="wpfean-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Product', 'ean-for-woocommerce' ); ?></th>
					<th scope="col"><?php echo esc_html( get_option( 'alg_wc_ean_title', __( 'EAN', 'ean-for-woocommerce' ) ) ); ?></th>
					<?php if ( $gtin ) : ?>
						<th scope="col"><?php esc_html_e( 'WooCommerce GTIN', 'ean-for-woocommerce' ); ?></th>
					<?php endif; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array_slice( $ids, ( $page - 1 ) * $per_page, $per_page ) as $id ) : ?>
					<?php $edit_id = ( 'product_variation' === get_post_type( $id ) ? wp_get_post_parent_id( $id ) : $id ); ?>
					<tr>
						<td><a href="<?php echo esc_url( admin_url( 'post.php?post=' . $edit_id . '&action=edit' ) ); ?>"><?php echo esc_html( wp_strip_all_tags( get_the_title( $id ) ) ); ?></a> #<?php echo esc_html( $id ); ?></td>
						<td><?php echo esc_html( wpfactory_wc_ean()->core->get_ean( $id ) ); ?></td>
						<?php if ( $gtin ) : ?>
							<td><?php echo esc_html( get_post_meta( $id, WPFactory_WC_EAN_GTIN::GTIN_KEY, true ) ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<div class="wpfean-pages">
			<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&wpfactory_wc_ean_check=' . $problem ) ); ?>"><?php esc_html_e( 'Open in the products list', 'ean-for-woocommerce' ); ?></a>
			<?php if ( $pages > 1 ) : ?>
				<?php if ( $page > 1 ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'report_page', $page - 1, $url ) . '#wpfean-report' ); ?>"><?php esc_html_e( 'Previous', 'ean-for-woocommerce' ); ?></a>
				<?php endif; ?>
				<span>
					<?php
					/* Translators: %1$s: Page number, %2$s: Number of pages. */
					echo esc_html( sprintf( __( 'Page %1$s of %2$s', 'ean-for-woocommerce' ), number_format_i18n( $page ), number_format_i18n( $pages ) ) );
					?>
				</span>
				<?php if ( $page < $pages ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'report_page', $page + 1, $url ) . '#wpfean-report' ); ?>"><?php esc_html_e( 'Next', 'ean-for-woocommerce' ); ?></a>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

}

endif;

return new WPFactory_WC_EAN_Settings_Code_Check();
