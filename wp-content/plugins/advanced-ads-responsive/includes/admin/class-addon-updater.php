<?php
/**
 * Addon Updater.
 *
 * @package AdvancedAds\AMP
 * @author  Advanced Ads <info@wpadvancedads.com>
 */

namespace AdvancedAds\AMP\admin;

use AdvancedAds\Framework\EDD\Addon_Updater as Base;

defined( 'ABSPATH' ) || exit;

/**
 * Addon Updater.
 */
class Addon_Updater extends Base {

	/**
	 * Get plugin unique id.
	 *
	 * @return string
	 */
	public function get_id(): string {
		return 'responsive';
	}

	/**
	 * Get the data for the plugin.
	 *
	 * @return array
	 */
	public function get_data(): array {
		return [
			'name'         => 'AMP Ads',
			'version'      => AAR_VERSION,
			'path'         => AA_AMP_ABSPATH . 'responsive-ads.php',
			'options_slug' => 'advanced-ads-responsive',
		];
	}
}
