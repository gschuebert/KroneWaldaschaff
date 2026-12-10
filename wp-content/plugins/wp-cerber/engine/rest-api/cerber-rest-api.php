<?php
/*
 * Copyright (C) 2015-2026 Cerber Tech Inc., https://wpcerber.com
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * This file is part of WP Cerber Security.
 *
 * WP Cerber Security is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *
 * WP Cerber Security is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY, without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with WP Cerber Security. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * REST API access restrictions.
 *
 * Decides whether a request to the WordPress REST API is permitted by the WP Cerber settings and blocks it if not.
 *
 * This file contains function definitions only. It runs no business logic and registers no hooks when it is included.
 * Request classification, cerber_is_rest_url() and CRB_Request::get_rest_api_path(), stays with CRB_Request.
 */

// If this file is called directly, abort executing.
if ( ! defined( 'WPINC' ) ) {
	exit;
}

/**
 * REST API authentication context: WordPress has authenticated the request with a valid "logged in" cookie
 * and has verified the REST API nonce sent with it.
 *
 * @since 10.3.0
 */
const CRB_REST_AUTH_COOKIE_NONCE = 'cookie_nonce';

/**
 * Apply the WP Cerber REST API restrictions to the current request.
 *
 * Disables the WordPress REST API for the current request if the IP address of the request is denied,
 * or if the request is a REST API request that the WP Cerber settings do not permit.
 *
 * A request denied by the REST API settings or by the country rules for the REST API that may be covered
 * by a built-in compatibility exception is not decided here: see cerber_defer_rest_api_denial().
 *
 * Side effects: sets the activity status in CRB_Globals, removes the WordPress REST API hooks and,
 * for a REST API request that is not permitted, logs it and terminates the request with
 * the "forbidden" page. For a deferred request, registers WordPress hooks that make the decision.
 *
 * @return void
 */
function cerber_rest_api_access_control() {

	$wp_cerber = get_wp_cerber();

	if ( $wp_cerber->isDeny() ) {
		cerber_block_rest_api();
	}
    elseif ( cerber_is_rest_url() ) {

		// The REST API settings are checked first, then the country rules for the REST API

		$denial_status = 0;
		$denial_setting_id = '';

		if ( ! cerber_is_rest_permitted() ) {
			$denial_status = 520;
		}
        elseif ( ! cerber_geo_allowed( 'geo_restapi' ) ) {
			$denial_status = 16;
			$denial_setting_id = 'geo_restapi';
		}

		if ( ! $denial_status ) {
			return;
		}

		// WordPress has not authenticated the REST API request or resolved its route yet, so a request
		// that may be covered by a built-in compatibility exception is decided later, by WordPress hooks.
		if ( cerber_defer_rest_api_denial( $denial_status, $denial_setting_id ) ) {
			return;
		}

		CRB_Globals::set_act_status( $denial_status, $denial_setting_id );
		cerber_block_rest_api();
	}
}

/**
 * Check if the WP Cerber settings permit access to the current REST request route
 *
 * @return bool True if the route is allowed
 */
function cerber_is_rest_permitted() {

	$rest_path = CRB_Request::get_rest_api_path();

	// Exception: application passwords route @since WP Cerber 8.8 & WP 5.6 -> permissions are checked in the WP core
	if ( preg_match( '#^wp/v\d+/users/\d+/application-passwords#', $rest_path ) ) {

		return true;
	}

	$opt = crb_get_settings();

	if ( ! empty( $opt['norestuser'] ) ) {

		// Detect the core users routes the way WordPress dispatches them: rest_api_loaded() strips trailing
		// slashes and backslashes, WP_REST_Server matches routes case-insensitively, and "$" also matches before
		// a final newline. Do not add the D modifier (reopens the newline variant) or u (fails on invalid UTF-8).
		if ( preg_match( '#^wp/[^/]*/users(?:/|$)#i', untrailingslashit( $rest_path ) ) ) {

			if ( is_super_admin() ) {

				CRB_Globals::$req_status = 509;
				return true;
			}

			if ( crb_wp_user_has_role( $opt['norestuser_roles'] ) ) {

				CRB_Globals::$req_status = 509;
				CRB_Globals::set_ctrl_setting( 'norestuser_roles' );

				return true;
			}

			CRB_Globals::set_ctrl_setting( 'norestuser' );

			return false;
		}

	}

	if ( empty( $opt['norest'] ) ) {

		return true;
	}

	CRB_Globals::set_ctrl_setting( 'norest' );

	CRB_Globals::$user_id = get_current_user_id();

	if ( $opt['restauth']
	     && is_user_logged_in() ) {

		CRB_Globals::set_ctrl_setting( 'restauth' );

		return true;
	}

	if ( ! empty( $opt['restwhite'] ) ) {

		$namespace = substr( $rest_path, 0, strpos( $rest_path, '/' ) );

		foreach ( $opt['restwhite'] as $allowed ) {
			if ( $allowed == $namespace ) {

				CRB_Globals::$req_status = 503;
				CRB_Globals::set_ctrl_setting( 'restwhite' );

				return true;
			}
		}

	}

	if ( crb_wp_user_has_role( $opt['restroles'] ) ) {

		CRB_Globals::$req_status = 509;
		CRB_Globals::set_ctrl_setting( 'restroles' );

		return true;
	}

	return false;
}

/**
 * Disable REST API
 *
 */
function cerber_block_rest_api() {
	// OLD WP
	add_filter( 'json_enabled', '__return_false' );
	add_filter( 'json_jsonp_enabled', '__return_false' );
	// @since WP 4.7
	add_filter( 'rest_jsonp_enabled', '__return_false' );
	// Links
	remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
	remove_action( 'template_redirect', 'rest_output_link_header', 11 );
	// Default REST API hooks from default-filters.php
	remove_action( 'init', 'rest_api_init' );
	remove_action( 'rest_api_init', 'rest_api_default_filters', 10 );
	remove_action( 'rest_api_init', 'register_initial_settings', 10 );
	remove_action( 'rest_api_init', 'create_initial_rest_routes', 99 );
	remove_action( 'parse_request', 'rest_api_loaded' );

	if ( cerber_is_rest_url() ) {
		cerber_log( 70 );
		cerber_forbidden_page();
	}
}

/**
 * Check if a REST API request is covered by a built-in WordPress core compatibility exception.
 *
 * This is the single registry of REST API requests that WordPress core itself depends on and that
 * the WP Cerber REST API restrictions must not deny: the REST API settings, including the user
 * enumeration restriction for REST API, and the country rules for the REST API. The registry is developer-controlled: it has no settings and no registration API.
 *
 * It is a pure predicate. It reads no request data, authenticates nothing and has no side effects.
 * The caller must pass the context WordPress itself has established for the REST API request being
 * dispatched, and stays responsible for enforcement, logging and any other security checks.
 * A covered request is exempt from the REST API restrictions only: the exception grants no capability
 * and the native WordPress permission checks of the route still apply.
 *
 * @param string $rest_route The route of the request as resolved by WordPress, with the leading slash:
 *                           WP_REST_Request::get_route(). It is matched as a whole, case-insensitively,
 *                           as WordPress matches routes.
 * @param string $http_method The effective HTTP method in upper case, after any method override
 *                            is applied by WordPress: WP_REST_Request::get_method().
 * @param string $authentication_context How WordPress has authenticated the request:
 *                                       CRB_REST_AUTH_COOKIE_NONCE, or an empty string for anything else,
 *                                       including no authentication.
 *
 * @return bool True if the request is covered by an exception.
 *
 * @since 10.3.0
 */
function crb_is_rest_api_compatibility_exception( string $rest_route, string $http_method, string $authentication_context ): bool {

	$compatibility_exceptions = array(
		array(
			'rest_route'             => '/wp/v2/users/me',
			'http_method'            => 'GET',
			'authentication_context' => CRB_REST_AUTH_COOKIE_NONCE,
			'rationale'              => 'WordPress core retrieves the information of the current user in the background'
			                            . ' while the user navigates the admin screens, with no explicit user action:'
			                            . ' GET /wp/v2/users/me?context=edit&_locale=user. The query parameters are'
			                            . ' not conditions. The route returns the current user only, so it cannot be'
			                            . ' used to enumerate users.',
		),
	);

	foreach ( $compatibility_exceptions as $compatibility_exception ) {

		// Route names are ASCII by format, so a byte-wise case-insensitive comparison is sufficient
		if ( $compatibility_exception['http_method'] === $http_method
		     && $compatibility_exception['authentication_context'] === $authentication_context
		     && 0 === strcasecmp( $compatibility_exception['rest_route'], $rest_route ) ) {

			return true;
		}
	}

	return false;
}

/**
 * Defer the denial of the current REST API request if it may be covered by a built-in compatibility exception.
 *
 * It must be called on the "init" action at the latest, when the REST API settings or the country rules
 * for the REST API deny the current request. At that point WordPress has neither authenticated the REST API
 * request nor resolved its route and method, so the request is only a candidate. If it is one, the final
 * decision is made by the hooks registered here, and it is made for every REST API request WordPress
 * dispatches while serving the current HTTP request:
 *
 * - A dispatched request covered by crb_is_rest_api_compatibility_exception() is exempt from the restriction
 *   that denied the HTTP request, whichever of the two it is.
 * - Anything else is denied exactly as a request that is not deferred, with the given reason: this includes
 *   a failed REST API authentication, a missing nonce, another route or method, a batch request and
 *   an internal request for a different route.
 * - A request that WordPress does not serve as a REST API request is not handled here: nothing is
 *   dispatched for it, so the REST API restrictions have nothing to protect.
 *
 * Side effects: registers WordPress hooks. The hooks set the activity and request statuses in CRB_Globals
 * and terminate a denied request with the "forbidden" page.
 *
 * @param int $denial_status The activity status that explains why the request is denied:
 *                           520 for the REST API settings, 16 for the country rules.
 * @param string $denial_setting_id The ID of the setting that denies the request. Empty if it is
 *                                  already registered in CRB_Globals.
 *
 * @return bool True if the decision is deferred and the caller must not deny the request.
 *              False if the request is not a candidate and the caller must deny it.
 *
 * @since 10.3.0
 */
function cerber_defer_rest_api_denial( int $denial_status, string $denial_setting_id = '' ): bool {

	// Candidate filter: no exception can apply to this route, or there is no valid authentication cookie.
	// It only limits which denied requests reach the WordPress REST API server, it permits nothing.
	// untrailingslashit() mirrors rest_api_loaded(), which also strips trailing backslashes from the route.
	if ( ! crb_is_rest_api_compatibility_exception( '/' . untrailingslashit( CRB_Request::get_rest_api_path() ), 'GET', CRB_REST_AUTH_COOKIE_NONCE )
	     || ! is_user_logged_in() ) {

		return false;
	}

	$is_undecided_before_cookie_check = false;

	// The request status before any exception is applied. It is restored if the request is denied after all.
	$initial_request_status = CRB_Globals::$req_status;

	$deny_deferred_request = function () use ( $denial_status, $denial_setting_id, $initial_request_status ) {
		CRB_Globals::$req_status = $initial_request_status;
		cerber_deny_rest_api_request( $denial_status, $denial_setting_id );
	};

	// The session authenticated by the cookie of the request and the REST API nonce. No user if there is none.
	$authenticated_session = array( 'user_id' => 0, 'session_token' => '' );

	// Evidence of the authentication mechanism. WordPress core verifies the cookie and the REST API nonce
	// in rest_cookie_check_errors(), priority 100. An empty result right before it means that no other
	// mechanism, such as application passwords (priority 90), has authenticated the request.
	// The result right after it is not sufficient evidence: another filter at the same priority can replace
	// the error of the core check, and the cookie flag of that check, $wp_rest_auth_cookie, is set by any
	// valid cookie, including a cookie of another user validated by a plugin. So the cookie of the request
	// and the nonce are verified here once more.

	add_filter( 'rest_authentication_errors', function ( $authentication_result ) use ( &$is_undecided_before_cookie_check ) {

		$is_undecided_before_cookie_check = empty( $authentication_result );

		return $authentication_result;
	}, 99 );

	add_filter( 'rest_authentication_errors', function ( $authentication_result ) use ( &$is_undecided_before_cookie_check, &$authenticated_session, $deny_deferred_request ) {

		// WordPress never dispatches a request that failed authentication, so it has to be denied here
		if ( is_wp_error( $authentication_result ) ) {
			$deny_deferred_request();
		}

		// The nonce is taken from the same sources and in the same order as in rest_cookie_check_errors()
		$rest_nonce = $_REQUEST['_wpnonce'] ?? $_SERVER['HTTP_X_WP_NONCE'] ?? '';

		$request_cookie_session = crb_get_request_cookie_session();

		// wp_verify_nonce() binds the nonce to the current user and to the session token of the "logged in"
		// cookie of the request, that is, to the session that has just been validated.
		$is_cookie_nonce_verified = $is_undecided_before_cookie_check
		                            && true === $authentication_result
		                            && $request_cookie_session['user_id']
		                            && is_string( $rest_nonce )
		                            && wp_verify_nonce( $rest_nonce, 'wp_rest' );

		if ( $is_cookie_nonce_verified ) {
			$authenticated_session = $request_cookie_session;
		}

		return $authentication_result;
	}, 101 );

	// The decision. It runs first for every dispatched REST API request, including internal ones,
	// so the exception cannot be inherited by a different route or method.

	add_filter( 'rest_pre_dispatch', function ( $pre_dispatch_result, $rest_server, $rest_request ) use ( &$authenticated_session, $deny_deferred_request ) {

		// The evidence holds for the authenticated session only, so it is checked again for every dispatch.
		// If the current user has been changed, or the session has been switched or destroyed since
		// the authentication, for example before an internal request, the request is not covered.
		$is_cookie_nonce_authenticated = $authenticated_session['user_id']
		                                 && $authenticated_session === crb_get_request_cookie_session();

		$authentication_context = $is_cookie_nonce_authenticated ? CRB_REST_AUTH_COOKIE_NONCE : '';

		if ( ! crb_is_rest_api_compatibility_exception( $rest_request->get_route(), $rest_request->get_method(), $authentication_context ) ) {
			$deny_deferred_request();
		}

		CRB_Globals::$req_status = 506;

		return $pre_dispatch_result;
	}, PHP_INT_MIN, 3 );

	return true;
}

/**
 * Return the session of the current user if the request itself is authenticated with that session.
 *
 * The request is authenticated with the session if the standard WordPress "logged in" cookie the browser
 * sent with the request is valid and its owner is the WordPress current user. The cookie is validated
 * on every call, so a session that has been destroyed or replaced is not returned. A valid cookie of
 * another user, and a current user set by other means, do not count.
 *
 * Side effects: validating the cookie fires the WordPress authentication cookie actions.
 *
 * @return array{user_id:int,session_token:string} The ID of the current user and the token of the session.
 *         A zero ID and an empty token if the request is not authenticated with a session of the current user.
 *
 * @since 10.3.0
 */
function crb_get_request_cookie_session(): array {

	$no_session = array( 'user_id' => 0, 'session_token' => '' );

	// PHP turns a cookie sent with array notation into an array, which WordPress cannot handle

	$request_cookie_string = $_COOKIE[ LOGGED_IN_COOKIE ] ?? '';

	if ( ! is_string( $request_cookie_string )
	     || '' === $request_cookie_string
	     || ! is_user_logged_in() ) {

		return $no_session;
	}

	// The cookie is passed explicitly, so the validated cookie is the cookie of the request by construction

	$cookie_user_id = (int) wp_validate_auth_cookie( $request_cookie_string, 'logged_in' );

	if ( ! $cookie_user_id
	     || $cookie_user_id !== get_current_user_id() ) {

		return $no_session;
	}

	$cookie_elements = wp_parse_auth_cookie( $request_cookie_string, 'logged_in' );

	return array( 'user_id' => $cookie_user_id, 'session_token' => (string) ( $cookie_elements['token'] ?? '' ) );
}

/**
 * Deny the current REST API request because a WP Cerber REST API restriction does not permit it.
 *
 * Side effects: sets the activity status in CRB_Globals, logs the denied request and terminates it
 * with the "forbidden" page. It does not return if the current request is a REST API request.
 *
 * @param int $denial_status The activity status that explains why the request is denied:
 *                           520 for the REST API settings, 16 for the country rules.
 * @param string $denial_setting_id The ID of the setting that denies the request. Empty if it is
 *                                  already registered in CRB_Globals.
 *
 * @return void
 *
 * @since 10.3.0
 */
function cerber_deny_rest_api_request( int $denial_status = 520, string $denial_setting_id = '' ) {

	CRB_Globals::set_act_status( $denial_status, $denial_setting_id );

	// The WordPress REST API server may have already declared a JSON response
	if ( ! headers_sent() ) {
		header( 'Content-Type: text/html; charset=UTF-8' );
	}

	cerber_block_rest_api();
}
