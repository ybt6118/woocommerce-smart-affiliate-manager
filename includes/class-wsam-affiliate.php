<?php
/**
 * Affiliate model & CRUD.
 *
 * @package WSAM
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WSAM_Affiliate
 */
class WSAM_Affiliate {

	/**
	 * User meta keys for contact details captured at registration.
	 */
	const META_WEBSITE = 'wsam_website';
	const META_PHONE   = 'wsam_phone';

	/**
	 * Valid affiliate statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		return array( 'pending', 'approved', 'rejected', 'suspended' );
	}

	/**
	 * Generate a unique affiliate code.
	 *
	 * @param int $user_id Optional user id used as a seed.
	 * @return string
	 */
	public function generate_code( $user_id = 0 ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		do {
			$code   = strtoupper( wp_generate_password( 8, false, false ) );
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE affiliate_code = %s", $code ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		} while ( $exists );
		return $code;
	}

	/**
	 * Create an affiliate record.
	 *
	 * @param array $data Affiliate fields.
	 * @return int|false Inserted id or false.
	 */
	public function create( array $data ) {
		global $wpdb;
		$table    = WSAM_Database::affiliates();
		$settings = new WSAM_Settings();

		$now      = current_time( 'mysql' );
		$status   = $settings->is_enabled( 'auto_approve_affiliates' ) ? 'approved' : 'pending';

		$defaults = array(
			'user_id'             => 0,
			'affiliate_code'      => $this->generate_code(),
			'custom_slug'         => '',
			'group_id'            => 0,
			'upline_id'           => 0,
			'max_links'           => -1,
			'can_set_own_slug'    => -1,
			'status'              => $status,
			'commission_type'     => $settings->get( 'default_commission_type' ),
			'commission_rate'     => (float) $settings->get( 'default_commission_rate' ),
			'payment_email'       => '',
			'bank_name'           => '',
			'bank_account_name'   => '',
			'bank_account_number' => '',
			'notes'               => '',
			'created_at'          => $now,
			'updated_at'          => $now,
		);
		$data = wp_parse_args( $data, $defaults );

		$result = $wpdb->insert(
			$table,
			array(
				'user_id'             => absint( $data['user_id'] ),
				'affiliate_code'      => sanitize_text_field( $data['affiliate_code'] ),
				'custom_slug'         => $this->sanitize_slug( $data['custom_slug'] ),
				'group_id'            => absint( $data['group_id'] ),
				'upline_id'           => absint( $data['upline_id'] ),
				'max_links'           => (int) $data['max_links'],
				'can_set_own_slug'    => (int) $data['can_set_own_slug'],
				'status'              => sanitize_key( $data['status'] ),
				'commission_type'     => sanitize_key( $data['commission_type'] ),
				'commission_rate'     => (float) $data['commission_rate'],
				'payment_email'       => sanitize_email( $data['payment_email'] ),
				'bank_name'           => sanitize_text_field( $data['bank_name'] ),
				'bank_account_name'   => sanitize_text_field( $data['bank_account_name'] ),
				'bank_account_number' => sanitize_text_field( $data['bank_account_number'] ),
				'notes'               => sanitize_textarea_field( $data['notes'] ),
				'created_at'          => $data['created_at'],
				'updated_at'          => $data['updated_at'],
			),
			array( '%d', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $result ) {
			return false;
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after an affiliate is created.
		 *
		 * @param int   $id   New affiliate id.
		 * @param array $data Affiliate data.
		 */
		do_action( 'wsam_affiliate_created', $id, $data );

		return $id;
	}

	/**
	 * Update an affiliate record.
	 *
	 * @param int   $id   Affiliate id.
	 * @param array $data Fields to update.
	 * @return bool
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();

		$fields  = array();
		$formats = array();
		$map     = array(
			'user_id'             => '%d',
			'affiliate_code'      => '%s',
			'custom_slug'         => '%s',
			'group_id'            => '%d',
			'upline_id'           => '%d',
			'max_links'           => '%d',
			'can_set_own_slug'    => '%d',
			'status'              => '%s',
			'commission_type'     => '%s',
			'commission_rate'     => '%f',
			'payment_email'       => '%s',
			'bank_name'           => '%s',
			'bank_account_name'   => '%s',
			'bank_account_number' => '%s',
			'notes'               => '%s',
		);

		foreach ( $map as $key => $format ) {
			if ( ! array_key_exists( $key, $data ) ) {
				continue;
			}
			switch ( $key ) {
				case 'user_id':
				case 'group_id':
				case 'upline_id':
					$fields[ $key ] = absint( $data[ $key ] );
					break;
				case 'max_links':
				case 'can_set_own_slug':
					$fields[ $key ] = (int) $data[ $key ];
					break;
				case 'custom_slug':
					$fields[ $key ] = $this->sanitize_slug( $data[ $key ] );
					break;
				case 'commission_rate':
					$fields[ $key ] = (float) $data[ $key ];
					break;
				case 'payment_email':
					$fields[ $key ] = sanitize_email( $data[ $key ] );
					break;
				case 'notes':
					$fields[ $key ] = sanitize_textarea_field( $data[ $key ] );
					break;
				case 'status':
				case 'commission_type':
					$fields[ $key ] = sanitize_key( $data[ $key ] );
					break;
				default:
					$fields[ $key ] = sanitize_text_field( $data[ $key ] );
			}
			$formats[] = $format;
		}

		if ( empty( $fields ) ) {
			return false;
		}
		$fields['updated_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$result = $wpdb->update( $table, $fields, array( 'id' => absint( $id ) ), $formats, array( '%d' ) );

		/**
		 * Fires after an affiliate is updated.
		 *
		 * @param int   $id     Affiliate id.
		 * @param array $fields Updated fields.
		 */
		do_action( 'wsam_affiliate_updated', absint( $id ), $fields );

		return false !== $result;
	}

	/**
	 * Admin display block for an affiliate: name, email and code.
	 *
	 * @param object|null $affiliate    Affiliate row.
	 * @param int         $fallback_id  Id to show when the row is missing.
	 * @return string Escaped HTML.
	 */
	public static function admin_label( $affiliate, $fallback_id = 0 ) {
		if ( ! $affiliate ) {
			return $fallback_id ? esc_html( '#' . absint( $fallback_id ) ) : '&mdash;';
		}
		$user  = ! empty( $affiliate->user_id ) ? get_userdata( (int) $affiliate->user_id ) : null;
		$name  = '';
		$email = '';
		if ( $user ) {
			$name  = trim( $user->first_name . ' ' . $user->last_name );
			$name  = '' !== $name ? $name : $user->display_name;
			$email = $user->user_email;
		}
		if ( '' === $email && ! empty( $affiliate->payment_email ) ) {
			$email = $affiliate->payment_email;
		}
		$out = '<strong>' . esc_html( '' !== $name ? $name : '#' . absint( $affiliate->id ) ) . '</strong>';
		if ( '' !== $email ) {
			$out .= '<br><a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>';
		}
		if ( ! empty( $affiliate->affiliate_code ) ) {
			$out .= '<br><small><code>' . esc_html( $affiliate->affiliate_code ) . '</code></small>';
		}
		return $out;
	}

	/**
	 * Change status and trigger notification hooks.
	 *
	 * @param int    $id     Affiliate id.
	 * @param string $status New status.
	 * @return bool
	 */
	public function set_status( $id, $status ) {
		if ( ! in_array( $status, self::statuses(), true ) ) {
			return false;
		}
		$ok = $this->update( $id, array( 'status' => $status ) );
		if ( $ok ) {
			do_action( 'wsam_affiliate_status_changed', absint( $id ), $status );
		}
		return $ok;
	}

	/**
	 * Delete an affiliate.
	 *
	 * @param int $id Affiliate id.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$table  = WSAM_Database::affiliates();
		$result = $wpdb->delete( $table, array( 'id' => absint( $id ) ), array( '%d' ) );
		return false !== $result;
	}

	/**
	 * Get an affiliate row by id.
	 *
	 * @param int $id Affiliate id.
	 * @return object|null
	 */
	public function get( $id ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Get an affiliate by unique code.
	 *
	 * @param string $code Affiliate code.
	 * @return object|null
	 */
	public function get_by_code( $code ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE affiliate_code = %s", sanitize_text_field( $code ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Sanitize a custom slug (letters, numbers, dashes; lowercased).
	 *
	 * @param string $slug Raw slug.
	 * @return string
	 */
	public function sanitize_slug( $slug ) {
		$slug = sanitize_title( (string) $slug );
		return substr( $slug, 0, 120 );
	}

	/**
	 * Get an affiliate by their personalized custom slug.
	 *
	 * @param string $slug Custom slug.
	 * @return object|null
	 */
	public function get_by_slug( $slug ) {
		global $wpdb;
		$slug = $this->sanitize_slug( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$table = WSAM_Database::affiliates();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE custom_slug = %s", $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Resolve an affiliate from a referral value, matching either the
	 * random affiliate code or a personalized custom slug.
	 *
	 * @param string $value Referral value from the URL.
	 * @return object|null
	 */
	public function get_by_code_or_slug( $value ) {
		$affiliate = $this->get_by_code( $value );
		if ( $affiliate ) {
			return $affiliate;
		}
		return $this->get_by_slug( $value );
	}

	/**
	 * Whether a custom slug is available (not used as another affiliate's
	 * code or slug). Reserved values are also rejected.
	 *
	 * @param string $slug         Desired slug.
	 * @param int    $affiliate_id Affiliate id to exclude (self).
	 * @return bool
	 */
	public function is_slug_available( $slug, $affiliate_id = 0 ) {
		global $wpdb;
		$slug = $this->sanitize_slug( $slug );
		if ( '' === $slug ) {
			return false;
		}

		/**
		 * Filter reserved slugs that affiliates may not use.
		 *
		 * @param array $reserved Reserved slugs.
		 */
		$reserved = apply_filters( 'wsam_reserved_slugs', array( 'admin', 'ref', 'affiliate', 'wp', 'wp-admin', 'shop', 'cart', 'checkout', 'my-account' ) );
		if ( in_array( $slug, array_map( 'sanitize_title', (array) $reserved ), true ) ) {
			return false;
		}

		// The name becomes a clean root-level link (home_url('/name')), so it must
		// not collide with an existing page/post/product slug, or the link would
		// open that content instead of tracking the referral.
		if ( $this->slug_reserved_by_content( $slug ) ) {
			return false;
		}

		$table = WSAM_Database::affiliates();
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE ( affiliate_code = %s OR custom_slug = %s ) AND id <> %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL
				$slug,
				$slug,
				absint( $affiliate_id )
			)
		);
		return empty( $found );
	}

	/**
	 * Whether a slug is already owned by a published page, post or product.
	 *
	 * Keeps a clean text referral link (home_url('/name')) from shadowing real
	 * site content.
	 *
	 * @param string $slug Sanitized slug.
	 * @return bool
	 */
	public function slug_reserved_by_content( $slug ) {
		$slug = $this->sanitize_slug( $slug );
		if ( '' === $slug ) {
			return true;
		}

		if ( get_page_by_path( $slug, OBJECT, 'page' ) ) {
			return true;
		}

		$post_types = get_post_types( array( 'public' => true ), 'names' );
		unset( $post_types['attachment'] );
		$hits = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => array_values( $post_types ),
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);

		/**
		 * Filter whether a slug is considered reserved by existing site content.
		 *
		 * @param bool   $reserved Whether the slug collides with content.
		 * @param string $slug     The slug being checked.
		 */
		return (bool) apply_filters( 'wsam_slug_reserved_by_content', ! empty( $hits ), $slug );
	}

	/**
	 * The value to use in referral URLs for an affiliate (custom slug if set).
	 *
	 * @param object $affiliate Affiliate row.
	 * @return string
	 */
	public function referral_code( $affiliate ) {
		if ( $affiliate && ! empty( $affiliate->custom_slug ) ) {
			return $affiliate->custom_slug;
		}
		return $affiliate ? $affiliate->affiliate_code : '';
	}

	/**
	 * Resolve whether an affiliate may set their own slug, honoring the
	 * per-affiliate override then the global setting.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return bool
	 */
	public function can_set_own_slug( $affiliate ) {
		if ( $affiliate && isset( $affiliate->can_set_own_slug ) && (int) $affiliate->can_set_own_slug >= 0 ) {
			return 1 === (int) $affiliate->can_set_own_slug;
		}
		return ( new WSAM_Settings() )->is_enabled( 'allow_affiliate_custom_slug' );
	}

	/**
	 * Resolve the maximum number of links an affiliate may create.
	 * Returns 0 for unlimited.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return int
	 */
	public function max_links( $affiliate ) {
		// Per-affiliate override wins.
		if ( $affiliate && isset( $affiliate->max_links ) && (int) $affiliate->max_links >= 0 ) {
			return (int) $affiliate->max_links;
		}
		$global = (int) ( new WSAM_Settings() )->get( 'max_links_per_affiliate', 0 );

		/**
		 * Filter the resolved max links for an affiliate. Affiliate tiers hook
		 * this to apply a group-level limit between the per-affiliate override
		 * and the global default.
		 *
		 * @param int    $global    Global max links (0 = unlimited).
		 * @param object $affiliate Affiliate row.
		 */
		return (int) apply_filters( 'wsam_affiliate_max_links', $global, $affiliate );
	}

	/**
	 * Count the links an affiliate currently owns.
	 *
	 * @param int  $affiliate_id     Affiliate id.
	 * @param bool $exclude_disabled Count only active/pending links (disabled ones free a slot).
	 * @return int
	 */
	public function link_count( $affiliate_id, $exclude_disabled = false ) {
		global $wpdb;
		$table = WSAM_Database::links();
		if ( $exclude_disabled ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE affiliate_id = %d AND status <> 'disabled'", absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE affiliate_id = %d", absint( $affiliate_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Whether an affiliate can create another link given their quota.
	 *
	 * Only counts active/pending links so that disabling a link frees a slot.
	 * Link creation is governed by affiliate status + the admin's quota — not
	 * by a WordPress capability — so converted users are never silently blocked.
	 *
	 * @param object $affiliate Affiliate row.
	 * @return bool
	 */
	public function can_create_link( $affiliate ) {
		if ( ! $affiliate || 'approved' !== $affiliate->status ) {
			return false;
		}
		$max = $this->max_links( $affiliate );
		if ( $max <= 0 ) {
			return true; // Unlimited.
		}
		$allowed = $this->link_count( $affiliate->id, true ) < $max;

		/**
		 * Filter whether an affiliate may create another link.
		 *
		 * @param bool   $allowed   Whether creation is allowed.
		 * @param object $affiliate Affiliate row.
		 * @param int    $max       Resolved max links (0 = unlimited).
		 */
		return (bool) apply_filters( 'wsam_can_create_link', $allowed, $affiliate, $max );
	}

	/**
	 * Get an affiliate by WordPress user id.
	 *
	 * @param int $user_id User id.
	 * @return object|null
	 */
	public function get_by_user( $user_id ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d", absint( $user_id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Query affiliates with basic filters + pagination.
	 *
	 * @param array $args Query args.
	 * @return array
	 */
	public function query( array $args = array() ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();

		$args = wp_parse_args(
			$args,
			array(
				'status'  => '',
				'search'  => '',
				'orderby' => 'created_at',
				'order'   => 'DESC',
				'per_page'=> 20,
				'page'    => 1,
			)
		);

		$where  = 'WHERE 1=1';
		$params = array();

		if ( $args['status'] && in_array( $args['status'], self::statuses(), true ) ) {
			$where   .= ' AND status = %s';
			$params[] = $args['status'];
		}
		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where   .= ' AND (affiliate_code LIKE %s OR payment_email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$allowed_orderby = array( 'id', 'created_at', 'status', 'commission_rate' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
		$order           = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		$sql   = "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
		$params[] = $per_page;
		$params[] = $offset;

		$prepared = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL
		return $wpdb->get_results( $prepared );
	}

	/**
	 * Count affiliates matching a status ('' for all).
	 *
	 * @param string $status Status filter.
	 * @return int
	 */
	public function count( $status = '' ) {
		global $wpdb;
		$table = WSAM_Database::affiliates();
		if ( $status && in_array( $status, self::statuses(), true ) ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = %s", $status ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Get the affiliate for the current logged-in user, if any.
	 *
	 * @return object|null
	 */
	public function current() {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		return $this->get_by_user( get_current_user_id() );
	}

	/**
	 * Build the referral URL for an affiliate code.
	 *
	 * The affiliate's main shareable link is now a clean text link built from
	 * their name — home_url('/name') — instead of a ?ref= query string. When a
	 * specific target URL or per-link slug is supplied (the product / category
	 * / per-link tracked links created in the link generator), the query-string
	 * form is kept so those continue to point at their target and track
	 * per-link, exactly as before.
	 *
	 * @param string $code       Affiliate name/code used as the clean path.
	 * @param string $target_url Base URL for a targeted link (defaults to home).
	 * @param string $link_slug  Optional wsam_link slug.
	 * @return string
	 */
	public function referral_url( $code, $target_url = '', $link_slug = '' ) {
		// Clean text link: home_url('/name'). Only for the plain personal link
		// (no specific target and no per-link slug).
		if ( '' === $target_url && '' === $link_slug ) {
			$url = home_url( '/' . rawurlencode( trim( (string) $code, '/' ) ) );

			/**
			 * Filter the clean personal referral URL.
			 *
			 * @param string $url  The clean referral URL.
			 * @param string $code The affiliate name/code.
			 */
			return apply_filters( 'wsam_referral_url', $url, $code );
		}

		// Query-string form for targeted / per-link tracked links (unchanged).
		$settings = new WSAM_Settings();
		$param    = $settings->get( 'referral_param', 'ref' );
		$base     = $target_url ? $target_url : home_url( '/' );

		$query = array( $param => $code );
		if ( $link_slug ) {
			$query['wsam_link'] = $link_slug;
		}
		return add_query_arg( $query, $base );
	}
}
