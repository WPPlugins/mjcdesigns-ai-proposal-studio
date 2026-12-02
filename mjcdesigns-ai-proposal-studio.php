<?php
/**
 * Plugin Name: MJC Designs AI Proposal Studio
 * Description: A lightweight AI proposal tool for Bricks Builder with private previews and review before applying.
 * Version: 1.0.0
 * Author: MJC Designs
 * Author URI: https://mjcdesigns.github.io/mjcdesigns-ai-design-assistant-site/proposal-studio.html
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: mjcdesigns-ai-proposal-studio
 */

/**
 * Copyright (C) 2026 MJC Designs.
 *
 * This program is free software: you can redistribute it and/or modify it
 * under the GNU General Public License, version 2 or any later version.
 * It is distributed without any warranty, including implied warranties of
 * merchantability or fitness for a particular purpose, to the extent permitted
 * by applicable law. See LICENSE.txt for the full license and its limitations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MJCDESIGNS_AI_PROPOSAL_STUDIO_VERSION', '1.0.0' );
define( 'MJCDESIGNS_AI_PROPOSAL_STUDIO_CHAT_LIMIT', 100 );
define( 'MJCDESIGNS_AI_PROPOSAL_STUDIO_FILE', __FILE__ );
define( 'MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH', plugin_dir_path( __FILE__ ) );
define( 'MJCDESIGNS_AI_PROPOSAL_STUDIO_URL', plugin_dir_url( __FILE__ ) );

require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/class-api.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-chat.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-schema.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-change-review.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-abilities.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-preview.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-requests.php';
add_action( 'mjcdesigns_ai_proposal_studio_expire_lock', 'mjcdesigns_ai_proposal_studio_release_generation_lock', 10, 2 );
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-generate.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/design/api-apply.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/class-mjcdesigns-ai-proposal-studio-admin-pages.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/class-mjcdesigns-ai-proposal-studio-privacy.php';
require_once MJCDESIGNS_AI_PROPOSAL_STUDIO_PATH . 'includes/class-mjcdesigns-ai-proposal-studio-plugin.php';

MJCDesigns_AI_Proposal_Studio_Plugin::instance();
MJCDesigns_AI_Proposal_Studio_Privacy::register();
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'mjcdesigns_ai_proposal_studio_cleanup' );
	}
);
