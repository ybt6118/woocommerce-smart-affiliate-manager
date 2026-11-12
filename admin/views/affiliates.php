<?php
/**
 * Affiliates list view.
 *
 * @package WSAM
 * @var WSAM_Affiliates_List_Table $table
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$export_url = wp_nonce_url( add_query_arg( array( 'wsam_export' => 'affiliates' ), admin_url( 'admin.php?page=wsam-affiliates' ) ), 'wsam_export' );
?>
<div class="wrap wsam-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Affiliates', 'woocommerce-smart-affiliate-manager' ); ?></h1>
	<a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action"><?php esc_html_e( 'Export CSV', 'woocommerce-smart-affiliate-manager' ); ?></a>
	<hr class="wp-header-end" />

	<?php if ( isset( $_GET['created'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Affiliate created.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Affiliate updated.', 'woocommerce-smart-affiliate-manager' ); ?></p></div>
	<?php endif; ?>

	<?php include __DIR__ . '/partial-resend-notice.php'; ?>

	<div class="wsam-add-affiliate">
		<h2><?php esc_html_e( 'Add / Convert Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></h2>
		<form method="post">
			<?php wp_nonce_field( 'wsam_add_affiliate' ); ?>
			<table class="form-table">
				<tr>
					<th><label for="wsam_user_id"><?php esc_html_e( 'WordPress User', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
					<td>
						<?php
						// Users already registered as affiliates are shown but disabled.
						global $wpdb;
						$wsam_aff_table    = WSAM_Database::affiliates();
						$wsam_existing_ids = array_map( 'intval', (array) $wpdb->get_col( "SELECT user_id FROM {$wsam_aff_table}" ) ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery

						$wsam_user_q = isset( $_GET['wsam_user_q'] ) ? sanitize_text_field( wp_unslash( $_GET['wsam_user_q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
						// Large stores can have tens of thousands of users: never load them all.
						$wsam_user_args = array(
							'orderby' => '' !== $wsam_user_q ? 'display_name' : 'registered',
							'order'   => '' !== $wsam_user_q ? 'ASC' : 'DESC',
							'number'  => 100,
							'fields'  => 'all',
						);
						if ( '' !== $wsam_user_q ) {
							$wsam_user_args['search']         = '*' . $wsam_user_q . '*';
							$wsam_user_args['search_columns'] = array( 'user_login', 'user_email', 'user_nicename', 'display_name' );
						}
						$wsam_users = get_users( $wsam_user_args );
						?>
						<input type="search" id="wsam_user_search" value="<?php echo esc_attr( $wsam_user_q ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Type a name or email to filter…', 'woocommerce-smart-affiliate-manager' ); ?>" style="display:block;margin-bottom:6px;" autocomplete="off" />
						<select name="user_id" id="wsam_user_id" style="min-width:420px;max-width:100%;">
							<option value="0"><?php esc_html_e( '— Select user —', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<?php
							foreach ( $wsam_users as $wsam_u ) :
								$wsam_first = get_user_meta( $wsam_u->ID, 'first_name', true );
								$wsam_last  = get_user_meta( $wsam_u->ID, 'last_name', true );
								$wsam_name  = trim( $wsam_first . ' ' . $wsam_last );
								if ( '' === $wsam_name ) {
									$wsam_name = $wsam_u->display_name ? $wsam_u->display_name : $wsam_u->user_login;
								}
								$wsam_is_aff = in_array( (int) $wsam_u->ID, $wsam_existing_ids, true );
								$wsam_label  = sprintf( '%1$s — %2$s', $wsam_name, $wsam_u->user_email );
								if ( $wsam_is_aff ) {
									$wsam_label .= ' ' . __( '(already an affiliate)', 'woocommerce-smart-affiliate-manager' );
								}
								?>
								<option value="<?php echo esc_attr( $wsam_u->ID ); ?>" <?php disabled( $wsam_is_aff ); ?>><?php echo esc_html( $wsam_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php '' !== $wsam_user_q ? esc_html_e( 'Showing up to 100 matching users. Clear the box and press Enter to reset.', 'woocommerce-smart-affiliate-manager' ) : esc_html_e( 'Showing the 100 newest users. Type a name or email and press Enter to search all users.', 'woocommerce-smart-affiliate-manager' ); ?></p>
						<script>
						( function () {
							var input = document.getElementById( 'wsam_user_search' );
							var select = document.getElementById( 'wsam_user_id' );
							if ( ! input || ! select ) { return; }
							input.addEventListener( 'keydown', function ( e ) {
								if ( 'Enter' !== e.key ) { return; }
								e.preventDefault();
								window.location.href = <?php echo wp_json_encode( admin_url( 'admin.php?page=wsam-affiliates' ) ); ?> + '&wsam_user_q=' + encodeURIComponent( input.value.trim() );
							} );
							input.addEventListener( 'input', function () {
								var q = input.value.toLowerCase().trim();
								var firstMatch = null;
								Array.prototype.forEach.call( select.options, function ( opt ) {
									if ( '0' === opt.value ) { return; }
									var hit = ! q || opt.text.toLowerCase().indexOf( q ) !== -1;
									opt.hidden = ! hit;
									if ( hit && ! firstMatch && ! opt.disabled ) { firstMatch = opt; }
								} );
								if ( q && firstMatch ) { select.value = firstMatch.value; }
							} );
						} )();
						</script>
					</td>
				</tr>
				<tr>
					<th><label><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></label></th>
					<td>
						<select name="commission_type">
							<option value="percentage"><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
							<option value="fixed"><?php esc_html_e( 'Fixed', 'woocommerce-smart-affiliate-manager' ); ?></option>
						</select>
						<input type="number" step="0.01" min="0" name="commission_rate" value="10" />
					</td>
				</tr>
			</table>
			<p><button type="submit" name="wsam_add_affiliate" class="button button-primary"><?php esc_html_e( 'Add Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></button></p>
		</form>
	</div>

	<form method="get">
		<input type="hidden" name="page" value="wsam-affiliates" />
		<?php
		$table->search_box( __( 'Search affiliates', 'woocommerce-smart-affiliate-manager' ), 'wsam-affiliate' );
		?>
	</form>
	<form method="post">
		<?php
		wp_nonce_field( 'bulk-affiliates' );
		$table->display();
		?>
	</form>
</div>
