<?php
/**
 * Affiliate tiers / groups.
 *
 * Groups define a commission type + rate and an optional link limit. Affiliates
 * assigned to a group inherit those values when they have no per-affiliate
 * override, sitting between the affiliate-level and global-default commission.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Affiliate_Groups
 */
class WSAM_Affiliate_Groups {

	const MENU_SLUG    = 'wsam-tiers';
	const SAVE_ACTION  = 'wsam_save_group';
	const DELETE_ACTION = 'wsam_delete_group';
	const ASSIGN_ACTION = 'wsam_assign_groups';
	const CAP          = 'wsam_manage_affiliates';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_filter( 'wsam_resolve_commission_rate', array( $this, 'filter_rate' ), 10, 4 );
		add_filter( 'wsam_affiliate_max_links', array( $this, 'filter_max_links' ), 10, 2 );

		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_post_' . self::SAVE_ACTION, array( $this, 'handle_save' ) );
		add_action( 'admin_post_' . self::DELETE_ACTION, array( $this, 'handle_delete' ) );
		add_action( 'admin_post_' . self::ASSIGN_ACTION, array( $this, 'handle_assign' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  CRUD
	 * --------------------------------------------------------------------- */

	/**
	 * @param int $id Group id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::groups();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * @return array
	 */
	public function all() {
		global $wpdb;
		$table = WSAM_Database::groups();
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL,WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Create or update a group.
	 *
	 * @param array $data Group data (may include id).
	 * @return int Group id.
	 */
	public function save( array $data ) {
		global $wpdb;
		$table = WSAM_Database::groups();
		$now   = current_time( 'mysql' );

		$fields = array(
			'name'            => isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '',
			'commission_type' => ( isset( $data['commission_type'] ) && 'fixed' === $data['commission_type'] ) ? 'fixed' : 'percentage',
			'commission_rate' => isset( $data['commission_rate'] ) ? (float) $data['commission_rate'] : 0,
			'max_links'       => isset( $data['max_links'] ) ? (int) $data['max_links'] : -1,
			'updated_at'      => $now,
		);

		if ( ! empty( $data['id'] ) ) {
			$wpdb->update( $table, $fields, array( 'id' => absint( $data['id'] ) ), array( '%s', '%s', '%f', '%d', '%s' ), array( '%d' ) );
			return (int) $data['id'];
		}

		$fields['created_at'] = $now;
		$wpdb->insert( $table, $fields, array( '%s', '%s', '%f', '%d', '%s', '%s' ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a group and unassign its affiliates.
	 *
	 * @param int $id Group id.
	 */
	public function delete( $id ) {
		global $wpdb;
		$id = absint( $id );
		$wpdb->delete( WSAM_Database::groups(), array( 'id' => $id ), array( '%d' ) );
		// Detach affiliates from the deleted group.
		$wpdb->update( WSAM_Database::affiliates(), array( 'group_id' => 0 ), array( 'group_id' => $id ), array( '%d' ), array( '%d' ) );
	}

	/* --------------------------------------------------------------------- *
	 *  Commission / limit resolution
	 * --------------------------------------------------------------------- */

	/**
	 * Supply the group's commission when no higher-priority rate resolved.
	 *
	 * @param mixed       $result     Prior resolution (array or null).
	 * @param object      $affiliate  Affiliate row.
	 * @param int         $product_id Product id.
	 * @param object|null $link       Link row.
	 * @return mixed
	 */
	public function filter_rate( $result, $affiliate, $product_id, $link ) {
		if ( is_array( $result ) ) {
			return $result;
		}
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return $result;
		}
		$group = $this->get( (int) $affiliate->group_id );
		if ( $group && (float) $group->commission_rate > 0 ) {
			return array(
				'type' => $group->commission_type,
				'rate' => (float) $group->commission_rate,
			);
		}
		return $result;
	}

	/**
	 * Apply a group-level link limit.
	 *
	 * @param int    $max       Global max links.
	 * @param object $affiliate Affiliate row.
	 * @return int
	 */
	public function filter_max_links( $max, $affiliate ) {
		if ( ! $affiliate || empty( $affiliate->group_id ) ) {
			return $max;
		}
		$group = $this->get( (int) $affiliate->group_id );
		if ( $group && (int) $group->max_links >= 0 ) {
			return (int) $group->max_links;
		}
		return $max;
	}

	/* --------------------------------------------------------------------- *
	 *  Admin
	 * --------------------------------------------------------------------- */

	/**
	 * Register the submenu page.
	 */
	public function register_menu() {
		add_submenu_page(
			'wsam-dashboard',
			__( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ),
			__( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ),
			self::CAP,
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Save (create/update) a group.
	 */
	public function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::SAVE_ACTION );

		$this->save(
			array(
				'id'              => isset( $_POST['group_id'] ) ? absint( $_POST['group_id'] ) : 0,
				'name'            => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
				'commission_type' => isset( $_POST['commission_type'] ) ? sanitize_key( wp_unslash( $_POST['commission_type'] ) ) : 'percentage',
				'commission_rate' => isset( $_POST['commission_rate'] ) ? (float) $_POST['commission_rate'] : 0,
				'max_links'       => isset( $_POST['max_links'] ) && '' !== $_POST['max_links'] ? (int) $_POST['max_links'] : -1,
			)
		);

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'updated' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Delete a group.
	 */
	public function handle_delete() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::DELETE_ACTION );

		if ( isset( $_POST['group_id'] ) ) {
			$this->delete( absint( $_POST['group_id'] ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'deleted' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Bulk-assign affiliates to groups.
	 */
	public function handle_assign() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'woocommerce-smart-affiliate-manager' ) );
		}
		check_admin_referer( self::ASSIGN_ACTION );

		$assign = isset( $_POST['assign'] ) && is_array( $_POST['assign'] ) ? wp_unslash( $_POST['assign'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint'd below.
		$model  = new WSAM_Affiliate();
		foreach ( $assign as $affiliate_id => $group_id ) {
			$group_id = absint( $group_id );
			// Only assign to 0 (none) or a group that actually exists.
			if ( 0 !== $group_id && ! $this->get( $group_id ) ) {
				continue;
			}
			$model->update( absint( $affiliate_id ), array( 'group_id' => $group_id ) );
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'assigned' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Render the tiers management page.
	 */
	public function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$groups   = $this->all();
		$currency = get_woocommerce_currency_symbol();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Affiliate Tiers', 'woocommerce-smart-affiliate-manager' ); ?></h1>

			<?php foreach ( array( 'updated' => __( 'Tier saved.', 'woocommerce-smart-affiliate-manager' ), 'deleted' => __( 'Tier deleted.', 'woocommerce-smart-affiliate-manager' ), 'assigned' => __( 'Affiliates assigned.', 'woocommerce-smart-affiliate-manager' ) ) as $flag => $msg ) : ?>
				<?php if ( isset( $_GET[ $flag ] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
				<?php endif; ?>
			<?php endforeach; ?>

			<h2><?php esc_html_e( 'Existing tiers', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr>
					<th><?php esc_html_e( 'Name', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Commission', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></th>
					<th></th>
				</tr></thead>
				<tbody>
					<?php if ( empty( $groups ) ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'No tiers yet.', 'woocommerce-smart-affiliate-manager' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $groups as $g ) : ?>
							<tr>
								<td><?php echo esc_html( $g->name ); ?></td>
								<td><?php echo 'fixed' === $g->commission_type ? esc_html( $currency . number_format_i18n( $g->commission_rate, 2 ) ) : esc_html( number_format_i18n( $g->commission_rate, 2 ) . '%' ); ?></td>
								<td><?php echo ( (int) $g->max_links < 0 ) ? esc_html__( 'Inherit', 'woocommerce-smart-affiliate-manager' ) : ( 0 === (int) $g->max_links ? esc_html__( 'Unlimited', 'woocommerce-smart-affiliate-manager' ) : (int) $g->max_links ); ?></td>
								<td>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this tier?', 'woocommerce-smart-affiliate-manager' ) ); ?>');">
										<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE_ACTION ); ?>">
										<input type="hidden" name="group_id" value="<?php echo esc_attr( $g->id ); ?>">
										<?php wp_nonce_field( self::DELETE_ACTION ); ?>
										<button class="button-link delete"><?php esc_html_e( 'Delete', 'woocommerce-smart-affiliate-manager' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Add a tier', 'woocommerce-smart-affiliate-manager' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE_ACTION ); ?>">
				<?php wp_nonce_field( self::SAVE_ACTION ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Name', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="text" name="name" required></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Commission type', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td>
							<select name="commission_type">
								<option value="percentage"><?php esc_html_e( 'Percentage', 'woocommerce-smart-affiliate-manager' ); ?></option>
								<option value="fixed"><?php esc_html_e( 'Fixed amount', 'woocommerce-smart-affiliate-manager' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Commission rate', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="0.01" min="0" name="commission_rate" value="0"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Max links', 'woocommerce-smart-affiliate-manager' ); ?></th>
						<td><input type="number" step="1" name="max_links" value="-1"> <p class="description"><?php esc_html_e( '-1 = inherit global, 0 = unlimited, or a specific number.', 'woocommerce-smart-affiliate-manager' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save tier', 'woocommerce-smart-affiliate-manager' ) ); ?>
			</form>

			<?php if ( ! empty( $groups ) ) : ?>
				<hr>
				<h2><?php esc_html_e( 'Assign affiliates to tiers', 'woocommerce-smart-affiliate-manager' ); ?></h2>
				<?php
				$affiliates = ( new WSAM_Affiliate() )->query( array( 'per_page' => 200 ) );
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ASSIGN_ACTION ); ?>">
					<?php wp_nonce_field( self::ASSIGN_ACTION ); ?>
					<table class="widefat striped" style="max-width:620px">
						<thead><tr>
							<th><?php esc_html_e( 'Affiliate', 'woocommerce-smart-affiliate-manager' ); ?></th>
							<th><?php esc_html_e( 'Tier', 'woocommerce-smart-affiliate-manager' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $affiliates as $a ) : ?>
								<tr>
									<td><?php echo esc_html( $a->affiliate_code ); ?></td>
									<td>
										<select name="assign[<?php echo esc_attr( $a->id ); ?>]">
											<option value="0"><?php esc_html_e( '— None —', 'woocommerce-smart-affiliate-manager' ); ?></option>
											<?php foreach ( $groups as $g ) : ?>
												<option value="<?php echo esc_attr( $g->id ); ?>" <?php selected( (int) $a->group_id, (int) $g->id ); ?>><?php echo esc_html( $g->name ); ?></option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<?php submit_button( __( 'Save assignments', 'woocommerce-smart-affiliate-manager' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
