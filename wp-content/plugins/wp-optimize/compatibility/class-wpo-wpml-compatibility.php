<?php
if (!defined('ABSPATH')) {
	die('No direct access allowed');
}

/**
 * Adds compatibility for WPML plugin.
 */
class WPO_WPML_Compatibility {

	/**
	 * Instance of this class
	 *
	 * @var WPO_WPML_Compatibility|null
	 */
	protected static $instance = null;

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action('wpo_homepage_cache_deleted', array($this, 'delete_homepage_cache_for_all_languages'));
	}

	/**
	 * Returns singleton instance.
	 *
	 * @return WPO_WPML_Compatibility
	 */
	public static function instance() {
		if (null === self::$instance) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Deletes cached homepage files for all non-default WPML languages.
	 *
	 * @return void
	 */
	public function delete_homepage_cache_for_all_languages() {
		$languages = apply_filters('wpml_active_languages', null, array('skip_missing' => 0));
		if (!is_array($languages) || empty($languages)) {
			return;
		}

		$default_language = apply_filters('wpml_default_language', null);
		$default_home = untrailingslashit(get_home_url(get_current_blog_id()));
		$purged = false;

		foreach (array_keys($languages) as $language_code) {
			if ($language_code === $default_language) {
				continue;
			}

			$homepage_url = apply_filters('wpml_permalink', home_url('/'), $language_code);
			if (!is_string($homepage_url) || '' === $homepage_url) {
				continue;
			}

			if (untrailingslashit($homepage_url) === $default_home) {
				continue;
			}

			WPO_Page_Cache::delete_cache_by_url($homepage_url);
			$purged = true;
		}

		if ($purged) {
			WPO_Page_Cache::instance()->file_log("Cache for associated WPML language homepage URLs have been purged");
		}
	}
}
