<?php

/**
 * Information pages for the Proposal Studio admin menu.
 *
 * @package MJCDesignsAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class MJCDesigns_AI_Proposal_Studio_Admin_Pages {

	private const MENU_SLUG = 'mjcdesigns-ai-proposal-studio';

	/** Keep navigation local to this plugin's own admin pages. */
	public static function render_navigation( $active ) {
		$pages = array(
			'dashboard'    => array( self::MENU_SLUG, __( 'Dashboard', 'mjcdesigns-ai-proposal-studio' ) ),
			'about'        => array( self::MENU_SLUG . '-about', __( 'About', 'mjcdesigns-ai-proposal-studio' ) ),
			'capabilities' => array( self::MENU_SLUG . '-capabilities', __( 'Capabilities', 'mjcdesigns-ai-proposal-studio' ) ),
			'privacy'      => array( self::MENU_SLUG . '-privacy', __( 'Privacy', 'mjcdesigns-ai-proposal-studio' ) ),
			'terms'        => array( self::MENU_SLUG . '-terms', __( 'Terms and Conditions', 'mjcdesigns-ai-proposal-studio' ) ),
			'faq'          => array( self::MENU_SLUG . '-faq', __( 'FAQ', 'mjcdesigns-ai-proposal-studio' ) ),
		);
		?>
		<nav class="mjc-proposal-admin-nav" aria-label="<?php esc_attr_e( 'Proposal Studio information pages', 'mjcdesigns-ai-proposal-studio' ); ?>">
			<?php foreach ( $pages as $key => $page ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page[0] ) ); ?>"
				<?php
				if ( $key === $active ) :
					?>
					aria-current="page"
				<?php endif; ?>><?php echo esc_html( $page[1] ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/** Show the same related-plugin recommendation on the dashboard and subpages. */
	public static function render_recommendation() {
		?>
		<aside class="mjc-proposal-admin-suggestion" aria-labelledby="mjc-proposal-suggestion-title">
			<div class="mjc-proposal-admin-suggestion-copy">
				<span class="mjc-proposal-admin-suggestion-eyebrow"><?php esc_html_e( 'ALSO FROM MJC DESIGNS', 'mjcdesigns-ai-proposal-studio' ); ?></span>
				<h2 id="mjc-proposal-suggestion-title"><?php esc_html_e( 'MJC Designs AI Design Assistant for Bricks Builder', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
				<p><?php esc_html_e( 'Explore a broader Bricks design workspace with page selection, reviewed AI proposals, an HTML and CSS workspace, and Content to Pages tools.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			</div>
			<a class="mjc-proposal-admin-suggestion-button" href="<?php echo esc_url( 'https://wordpress.org/plugins/mjcdesigns-ai-design-assistant-bricks/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View the plugin', 'mjcdesigns-ai-proposal-studio' ); ?> <span aria-hidden="true">↗</span></a>
		</aside>
		<?php
	}

	/** Reuse the contact treatment from the dashboard on each subpage. */
	public static function render_footer() {
		?>
		<footer class="mjc-proposal-admin-footer">
			<p><strong><?php esc_html_e( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ); ?></strong> <?php esc_html_e( 'is an independent third-party integration. It is not affiliated with or endorsed by Bricks Builder or its developers.', 'mjcdesigns-ai-proposal-studio' ); ?><br><?php esc_html_e( 'Made with care and offered freely. If you would like to share a little appreciation, I would be glad to hear from you.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<a class="mjc-proposal-admin-footer-button" href="<?php echo esc_url( 'mailto:mjcdesigns2k26@gmail.com' ); ?>"><?php esc_html_e( 'Say hello', 'mjcdesigns-ai-proposal-studio' ); ?></a>
		</footer>
		<?php
	}

	private static function open_page( $active, $eyebrow, $title, $intro ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'mjcdesigns-ai-proposal-studio' ) );
		}
		$grid_class = 'mjc-proposal-subpage-grid';
		if ( 'terms' === $active ) {
			$grid_class .= ' mjc-proposal-subpage-grid-terms';
		}
		?>
		<div id="mjc-proposal-studio-admin" class="mjc-proposal-studio-admin mjc-proposal-admin-subpage">
			<main class="mjc-proposal-admin-content">
				<header class="mjc-proposal-subpage-heading">
					<span class="mjc-proposal-subpage-eyebrow"><?php echo esc_html( $eyebrow ); ?></span>
					<h1><?php echo esc_html( $title ); ?></h1>
					<p><?php echo esc_html( $intro ); ?></p>
					<span class="mjc-proposal-admin-version"><?php echo esc_html( 'v' . MJCDESIGNS_AI_PROPOSAL_STUDIO_VERSION ); ?></span>
				</header>
				<?php self::render_navigation( $active ); ?>
				<div class="<?php echo esc_attr( $grid_class ); ?>">
		<?php
	}

	private static function close_page() {
		?>
				</div>
				<?php self::render_recommendation(); ?>
				<?php self::render_footer(); ?>
			</main>
		</div>
		<?php
	}

	/** Common Connector services are examples; the selected Connector determines the actual provider. */
	private static function provider_services() {
		return array(
			array(
				'OpenAI API',
				'https://platform.openai.com/docs/overview',
				'https://openai.com/policies/service-terms/',
				'https://openai.com/business-data/',
			),
			array(
				'Google Gemini API',
				'https://ai.google.dev/gemini-api/docs',
				'https://ai.google.dev/gemini-api/terms',
				'https://policies.google.com/privacy',
			),
			array(
				'Anthropic API',
				'https://www.anthropic.com/api',
				'https://www.anthropic.com/legal/commercial-terms',
				'https://www.anthropic.com/legal/data-processing-addendum',
			),
		);
	}

	/** Offer editable text through the WordPress Privacy Policy guide. */
	public static function register_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'When an authorized editor generates a design proposal with MJC Designs AI Proposal Studio, the selected AI provider receives the editor’s prompt, relevant saved Bricks page content and design settings, and any reference image the editor attaches. Full-page planning, image analysis, and validation retries may make additional requests. Stop generating cannot recall data already sent to a provider or prevent usage from a call already in progress. The plugin uses the WordPress AI Client and the provider configured under Settings → Connectors; it does not send this data to MJC Designs or store provider credentials.', 'mjcdesigns-ai-proposal-studio' ) . '</p>';
		$content .= '<p>' . esc_html__( 'The plugin keeps up to 100 recent chat messages per editor and document in private WordPress user metadata. Older messages are replaced by newer ones. Chat-save failure and recovery entries in Activity stay only in the open editor session. Captured saved-page data and any attached reference image stay in the open editor page’s memory until cleared or the page closes. Model and panel theme preferences are also stored in WordPress user metadata. Private proposal and recovery records contain saved Bricks element data and are stored in WordPress for up to 30 days. A temporary private preview copies the source page’s content and most post metadata for review and expires after one hour. Scheduled cleanup may run later on low-traffic sites. Applying or rejecting normally removes a proposal preview; if deletion fails, the plugin reports the problem and the preview remains protected by its expiry. A successful restore marks its recovery record used and attempts removal; confirmed Clear data removes that editor’s records and chat for the open page. Site backups and server logs follow the site’s own retention settings.', 'mjcdesigns-ai-proposal-studio' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Reference images are sent only for the current design request and are not added to the Media Library or saved in proposal records or chat history. A temporary Stop marker for the editor and document lasts up to 15 minutes after the latest stop. WordPress personal data tools can export chat messages, model and theme preferences, and private record details, or erase the requested user’s plugin-owned chat, records, and previews. The export does not include full Bricks page copies. Erasure does not change an applied saved page or browser-only layout preferences. Uninstalling removes the plugin’s WordPress records, chat, and preferences; Stop markers in a persistent site cache expire within 15 minutes of the latest stop. Review the selected provider’s current terms and data handling information, and adapt this text to the providers and data used on your site.', 'mjcdesigns-ai-proposal-studio' ) . '</p>';
		$content .= '<ul>';
		foreach ( self::provider_services() as $provider ) {
			$content .= '<li><a href="' . esc_url( $provider[1] ) . '">' . esc_html( $provider[0] ) . '</a> — <a href="' . esc_url( $provider[2] ) . '">' . esc_html__( 'terms', 'mjcdesigns-ai-proposal-studio' ) . '</a> · <a href="' . esc_url( $provider[3] ) . '">' . esc_html__( 'data handling', 'mjcdesigns-ai-proposal-studio' ) . '</a></li>';
		}
		$content .= '</ul>';
		$content .= '<p>' . esc_html__( 'The providers above are examples. Remove links for providers your site does not use, and add the service, terms, and data handling links for the Connector you actually select.', 'mjcdesigns-ai-proposal-studio' ) . '</p>';

		wp_add_privacy_policy_content( __( 'MJC Designs AI Proposal Studio', 'mjcdesigns-ai-proposal-studio' ), wp_kses_post( $content ) );
	}

	public static function render_privacy() {
		self::open_page(
			'privacy',
			__( 'MJC DESIGNS · DATA AND PRIVACY', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Privacy', 'mjcdesigns-ai-proposal-studio' ),
			__( 'What leaves your site, what stays in WordPress or the open editor, and how long the plugin keeps it.', 'mjcdesigns-ai-proposal-studio' )
		);
		?>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'AI REQUESTS', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Sent to your selected provider', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'When you confirm generation, the selected AI provider receives your prompt, the relevant saved Bricks document data and available design context, and any attached reference image. A recognized full-page request uses a separate planning call; an attached image uses a separate analysis call. Validation retries may add requests. Stop generating cannot recall data already sent to the provider or prevent usage from a call already in progress. Previous chat messages and proposals are not sent as design examples. The plugin does not send this data to MJC Designs or store provider credentials.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'EXTERNAL SERVICES', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'AI provider terms and data handling', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'WordPress Connectors determines which provider handles each request. These are examples of compatible services, not a list of services this plugin contacts on its own. Other Connectors may use different providers. Check the terms and data handling information for the provider and account you select before sending sensitive information.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<ul class="mjc-proposal-subpage-list mjc-proposal-provider-list">
				<?php foreach ( self::provider_services() as $provider ) : ?>
					<li><a href="<?php echo esc_url( $provider[1] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $provider[0] ); ?></a> · <a href="<?php echo esc_url( $provider[2] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'mjcdesigns-ai-proposal-studio' ); ?></a> · <a href="<?php echo esc_url( $provider[3] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Data handling', 'mjcdesigns-ai-proposal-studio' ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</section>
		<section class="mjc-proposal-subpage-card">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'OPEN EDITOR', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Captured version and reference image', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'The captured saved-page data, unfinished prompt, and attached reference image stay in the open editor page’s memory. They are cleared when that page closes or you confirm Clear data. Older browser-saved test chat is not imported; its browser copy is removed when the document opens successfully. The reference image is not saved in the chat log or Media Library. Launcher position and prompt-area height remain browser-only display preferences.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'WordPress', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Chat, private records, and preferences', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Up to 100 recent chat messages per user and Bricks document are stored in private WordPress user metadata until replaced, cleared, or erased. Model and panel theme preferences are stored there too. Private proposal and recovery records contain saved Bricks element data and are kept for up to 30 days. The temporary preview draft copies the source page’s content and most post metadata. Preview pages expire after one hour. Apply and Reject normally remove them sooner; if deletion fails, the plugin reports the problem and the preview remains protected by its expiry. A successful restore marks its recovery record used and attempts removal. WordPress scheduled cleanup can run late on low-traffic sites; site backups and server logs follow their own retention settings.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'YOUR CONTROLS', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Clear data and update your site policy', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'The panel’s confirmed Clear data action deletes your private proposals, previews, recovery backups, and WordPress chat for the open page, then clears its captured version, prompt, and image from the editor. It does not change the saved Bricks page or other users’ records. A temporary Stop marker for your document lasts up to 15 minutes after the latest stop. Uninstalling removes the plugin’s WordPress records, chat, and preferences; Stop markers in a persistent site cache expire within 15 minutes of the latest stop, and browser-only display preferences may remain on the device.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'WordPress administrators can use Tools → Export Personal Data to include your chat messages, model and theme preferences, and a summary of your private Proposal Studio records. Tools → Erase Personal Data removes that chat, those preferences, private records, and temporary previews for the requested user across this site. The export does not include full Bricks page copies; erasure does not change an applied saved page. Deleting a WordPress user removes that user’s plugin-owned records before WordPress can reassign their posts.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'WordPress provides suggested Proposal Studio text in the Privacy Policy guide. Site administrators can adapt that text to their configured provider and site practices.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<div class="mjc-proposal-privacy-actions">
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a class="mjc-proposal-admin-button" href="<?php echo esc_url( admin_url( 'options-privacy.php' ) ); ?>"><?php esc_html_e( 'Open WordPress Privacy settings', 'mjcdesigns-ai-proposal-studio' ); ?></a>
				<?php endif; ?>
				<?php if ( current_user_can( 'export_others_personal_data' ) ) : ?>
					<a class="mjc-proposal-admin-button" href="<?php echo esc_url( admin_url( 'export-personal-data.php' ) ); ?>"><?php esc_html_e( 'Export personal data', 'mjcdesigns-ai-proposal-studio' ); ?></a>
				<?php endif; ?>
				<?php if ( current_user_can( 'erase_others_personal_data' ) ) : ?>
					<a class="mjc-proposal-admin-button" href="<?php echo esc_url( admin_url( 'erase-personal-data.php' ) ); ?>"><?php esc_html_e( 'Erase personal data', 'mjcdesigns-ai-proposal-studio' ); ?></a>
				<?php endif; ?>
			</div>
		</section>
		<?php
		self::close_page();
	}

	public static function render_about() {
		self::open_page(
			'about',
			__( 'MJC DESIGNS · AI PROPOSAL STUDIO', 'mjcdesigns-ai-proposal-studio' ),
			__( 'About Proposal Studio', 'mjcdesigns-ai-proposal-studio' ),
			__( 'A lightweight way to request, preview, and approve AI design changes while working in the Bricks editor.', 'mjcdesigns-ai-proposal-studio' )
		);
		?>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'THE IDEA', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Design requests beside your page', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Proposal Studio adds a movable prompt panel to the Bricks editor. It reads the latest saved version of the open document and asks your selected model for changes using registered Bricks controls. Recognized full-page requests receive a separate design-planning call. A successful proposal creates a private preview; the saved page changes only when you confirm Apply.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'WORKFLOW', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'From prompt to reviewed design', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<ol class="mjc-proposal-subpage-steps">
				<li><?php esc_html_e( 'Connect a model in WordPress Settings → Connectors.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Open an editable document in Bricks and capture its latest saved version.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Write a design request and optionally attach one reference image. Use Stop generating if you need to cancel while the AI is working.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Review the private preview at desktop and mobile sizes, then apply or reject the proposal. Refresh Bricks after applying.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
			</ol>
		</section>
		<section class="mjc-proposal-subpage-card">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'INDEPENDENT PLUGIN', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Focused by design', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'This plugin works on the current document open in Bricks. It does not require the separate MJC Designs AI Design Assistant plugin. Its panel and WordPress records use their own identifiers and storage.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'MJC Designs develops Proposal Studio independently. Bricks Builder does not sponsor or endorse it.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'DATA FLOW', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Your model, your review', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'WordPress Connectors manages provider credentials. Generation sends your prompt, relevant saved Bricks data, available read-only page and design context, and any attached reference image to the selected provider. A recognized full-page request and an attached image each add a separate AI call. Previous chat messages and proposals are not sent as design examples. Chat is stored privately in WordPress user metadata; proposal and recovery records are also kept in WordPress. Clear data removes them for the current user and page after confirmation. See Terms and Conditions and FAQ for retention details.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<?php
		self::close_page();
	}

	public static function render_capabilities() {
		self::open_page(
			'capabilities',
			__( 'MJC DESIGNS · BUILDER TOOLKIT', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Capabilities', 'mjcdesigns-ai-proposal-studio' ),
			__( 'What Proposal Studio can change, how it protects saved work, and where its scope ends.', 'mjcdesigns-ai-proposal-studio' )
		);
		$ability_purposes      = array(
			'bricks/list-breakpoints'       => __( 'Reads available responsive breakpoints for proposal layout and validation.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-design-context'     => __( 'Reads a short design-system overview when the more specific design abilities do not provide a usable brief.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-color-palettes'    => __( 'Reads existing palette colors for optional visual guidance.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-global-variables'  => __( 'Reads existing color, spacing, and typography variables.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-global-classes'    => __( 'Reads reusable class names and selected style values.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-components'        => __( 'Reads summaries of reusable components and their variants.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-component'          => __( 'Reads a component structure when the prompt names that component.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-theme-styles'      => __( 'Lists theme styles and their conditions for design context.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-theme-styles'       => __( 'Reads selected theme style settings for visual guidance.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-page-structure'     => __( 'Reads a compact outline of the current saved page.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-page-settings'      => __( 'Reads relevant settings of the current saved page.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-page-elements'      => __( 'Captures the saved Bricks element data used as the proposal baseline.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/set-page-elements'      => __( 'Applies a confirmed proposal to the saved page.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-element-types'     => __( 'Lists registered element types available on this site.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/get-element-schema'     => __( 'Reads native element controls to validate proposed edits.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-dynamic-data-tags' => __( 'Lists valid dynamic tags when the request or page needs them.', 'mjcdesigns-ai-proposal-studio' ),
			'bricks/list-query-loop-types'  => __( 'Lists valid query loop types when the request or page needs them.', 'mjcdesigns-ai-proposal-studio' ),
		);
		$ability_categories    = array(
			'bricks-breakpoints' => __( 'Breakpoints', 'mjcdesigns-ai-proposal-studio' ),
			'bricks-design'      => __( 'Design system', 'mjcdesigns-ai-proposal-studio' ),
			'bricks-elements'    => __( 'Page elements', 'mjcdesigns-ai-proposal-studio' ),
			'bricks-reference'   => __( 'Bricks reference', 'mjcdesigns-ai-proposal-studio' ),
		);
		$required_abilities    = array( 'bricks/get-page-elements', 'bricks/set-page-elements', 'bricks/get-element-schema' );
		$conditional_abilities = array( 'bricks/get-component', 'bricks/list-dynamic-data-tags', 'bricks/list-query-loop-types' );
		$ability_statuses      = array();
		foreach ( mjcdesigns_ai_proposal_studio_context_ability_status() as $status ) {
			$ability_statuses[ $status['name'] ] = $status['enabled'];
		}
		$workflow_rows = array(
			array( __( 'Activity', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-list-view', __( 'Read full action and error details', 'mjcdesigns-ai-proposal-studio' ), __( 'Open Activity from the header or a short error notice in chat. Drag, resize, or minimize it and view local timestamps. Minimizing the assistant also minimizes Activity, Change Review, and the detached prompt area. Activity shares the private chat history and Clear data handling; proposal and recovery controls remain in chat.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'AI requests', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-chart-bar', __( 'Inspect request usage', 'mjcdesigns-ai-proposal-studio' ), __( 'Expand usage in chat for reported tokens, call stages, duration, and context size. Shared identical control descriptions and text-size budgets reduce repetition. Overlapping active requests for your open page are blocked. Stop generating lets you retry, although a provider call already in progress may still finish and count toward usage. Output-limit or provider refusal responses stop without automatic regeneration.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'AI direction', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-lightbulb', __( 'Plan a full-page request', 'mjcdesigns-ai-proposal-studio' ), __( 'Recognized page-wide prompts receive a separate page-specific concept, visual direction, and section outline before Bricks edits are generated.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'Reference image', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-format-image', __( 'Guide with one image', 'mjcdesigns-ai-proposal-studio' ), __( 'Attach or drop one JPG, PNG, or WebP image up to 5 MB with an image-capable model. The image guides generation but is not placed on the page.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'Review', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-visibility', __( 'Preview before applying', 'mjcdesigns-ai-proposal-studio' ), __( 'Creates a temporary private preview of the saved page with the proposed Bricks changes. The source page stays unchanged until Apply is confirmed.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'Change Review', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-editor-ul', __( 'Inspect actual proposal changes', 'mjcdesigns-ai-proposal-studio' ), __( 'Select Changes beside a proposal to compare its captured saved version with the proposed design. A separate draggable, resizable, and minimizable window lists added, removed, edited, moved, and reordered elements, with before/after setting values, clickable category filters, expandable groups for multiple setting changes on one element, and paginated results. It excludes unsaved editor changes and uses existing private snapshots without another AI request. It is available until Apply, Reject, or preview expiry.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'Saved state', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-backup', __( 'Compare and recover', 'mjcdesigns-ai-proposal-studio' ), __( 'Compares saved versions before generation and apply, asks before overwriting a changed page, and keeps an eligible one-time recovery backup for up to 30 days.', 'mjcdesigns-ai-proposal-studio' ) ),
			array( __( 'Page data', 'mjcdesigns-ai-proposal-studio' ), 'dashicons-trash', __( 'Clear proposals and panel data', 'mjcdesigns-ai-proposal-studio' ), __( 'After confirmation, deletes your private proposals, previews, recovery backups, and WordPress chat for this page, then clears captured panel data in the editor. The saved Bricks page remains.', 'mjcdesigns-ai-proposal-studio' ) ),
		);
		?>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide mjc-proposal-capabilities-card">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'BRICKS', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Supported Bricks AI abilities', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'The three required abilities read, validate, and apply saved page elements. Optional reads add context when enabled; component detail, dynamic tags, and query types are fetched only when relevant. A visual blog-card section can use static placeholder content without a query loop. A live post feed needs the enabled query-type ability and a validated Bricks object type. Enabled status reflects the Bricks site setting and does not override user permissions.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<div class="mjc-proposal-capabilities-table-wrap"><table class="mjc-proposal-capabilities-table mjc-proposal-abilities-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Bricks category', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Ability', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Use', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Purpose', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Site setting', 'mjcdesigns-ai-proposal-studio' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( mjcdesigns_ai_proposal_studio_tracked_abilities() as $name => $category ) : ?>
					<?php
					$use = __( 'Optional', 'mjcdesigns-ai-proposal-studio' );
					if ( in_array( $name, $required_abilities, true ) ) {
						$use = __( 'Required', 'mjcdesigns-ai-proposal-studio' );
					} elseif ( in_array( $name, $conditional_abilities, true ) ) {
						$use = __( 'Optional, when relevant', 'mjcdesigns-ai-proposal-studio' );
					}
					?>
					<tr>
						<td><span class="mjc-proposal-capability-category"><?php echo esc_html( $ability_categories[ $category ] ?? $category ); ?></span></td>
						<td><code class="mjc-proposal-ability-name"><?php echo esc_html( $name ); ?></code></td>
						<td><?php echo esc_html( $use ); ?></td>
						<td><?php echo esc_html( $ability_purposes[ $name ] ?? __( 'Provides Bricks context for proposals.', 'mjcdesigns-ai-proposal-studio' ) ); ?></td>
						<td><?php echo esc_html( ! empty( $ability_statuses[ $name ] ) ? __( 'Enabled', 'mjcdesigns-ai-proposal-studio' ) : __( 'Disabled', 'mjcdesigns-ai-proposal-studio' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide mjc-proposal-capabilities-card">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'PROPOSAL STUDIO', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Plugin workflow', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'These tools support design requests, private review, saved-page safeguards, and page-specific chat saved in WordPress.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<div class="mjc-proposal-capabilities-table-wrap"><table class="mjc-proposal-capabilities-table">
				<thead><tr><th scope="col"><?php esc_html_e( 'Category', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'Capability', 'mjcdesigns-ai-proposal-studio' ); ?></th><th scope="col"><?php esc_html_e( 'What it does', 'mjcdesigns-ai-proposal-studio' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $workflow_rows as $row ) : ?>
					<tr><td><span class="mjc-proposal-capability-category"><?php echo esc_html( $row[0] ); ?></span></td><td><span class="mjc-proposal-capability-name"><span class="dashicons <?php echo esc_attr( $row[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $row[2] ); ?></span></td><td><?php echo esc_html( $row[3] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table></div>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'BOUNDARIES', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'What this version does not manage', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<ul class="mjc-proposal-subpage-list mjc-proposal-subpage-list-columns">
				<li><?php esc_html_e( 'Unsaved Bricks editor changes are not included in a captured version.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Reference images guide the AI but are not uploaded to Media Library or placed on the page.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'The plugin does not write Custom CSS, scripts, PHP, custom HTML attributes, or unregistered Bricks controls. Native style values cannot contain CSS rules or embedded asset URLs.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Design Templates Manager, site image selection, and element-tree references are outside this version.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'The plugin does not publish a page or change Bricks global styles and settings.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
			</ul>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'REVIEW GUIDANCE', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Check the rendered design', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'By default, the assistant is instructed to use registered responsive Bricks controls, fluid widths, natural content heights, and readable contrast. It checks the proposed structure and settings at desktop, tablet, and mobile sizes for clipping, overflow, overlap, and unreadable content. Its validation checks native element settings and, for sparse full-page requests, section and styling coverage. It does not compare rendered screenshots or guarantee visual quality.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<ul class="mjc-proposal-subpage-list">
				<li><?php esc_html_e( 'Open the private preview at desktop, tablet, and mobile widths before applying.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Check text contrast, content clipping, spacing, images or placeholders, and links.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
				<li><?php esc_html_e( 'Keep a separate site backup for important work; the plugin’s recovery record is temporary and can be removed.', 'mjcdesigns-ai-proposal-studio' ); ?></li>
			</ul>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'REQUIREMENTS', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Connected and enabled', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Proposal Studio requires WordPress 7.0 or later, PHP 7.4 or later, Bricks 2.4 or later, the Bricks get-page-elements, set-page-elements, and get-element-schema AI abilities, and a compatible provider configured through WordPress Connectors.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<?php
		self::close_page();
	}

	public static function render_terms() {
		self::open_page(
			'terms',
			__( 'MJC DESIGNS · USE AND DATA', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Terms and Conditions', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Practical conditions and limitations for using Proposal Studio on your WordPress site.', 'mjcdesigns-ai-proposal-studio' )
		);
		?>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<span class="mjc-proposal-subpage-card-label"><?php esc_html_e( 'SITE OWNER NOTE', 'mjcdesigns-ai-proposal-studio' ); ?></span>
			<h2><?php esc_html_e( 'Usage guidance for your site', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'These are general plugin usage notes, not legal advice or a guarantee against claims. This page does not collect agreement to separate site terms or replace your site’s privacy notice, staff policies, or provider agreement. If your organization needs binding terms or recorded consent, have a qualified legal adviser adapt the wording for its users and jurisdiction and arrange the appropriate agreement process.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide">
			<h2><?php esc_html_e( 'Authorized use and review', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Use the plugin only on documents you are authorized to edit, and submit only content and images you have permission to share with the selected AI provider. Check whether a page contains personal, confidential, or licensed material before generating a proposal. AI output may be incomplete or unsuitable. Review the private preview at desktop, tablet, and mobile sizes before applying, and keep an independent site backup for important work. You decide whether to apply or reject each proposal.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'AI output is a design aid, not professional, legal, accessibility, security, or compliance advice. Check content accuracy, rights to use the result, accessibility, links, and behavior across devices, browsers, and site integrations before publishing. Preview and recovery records are temporary convenience features, not a replacement for an independent, tested site backup.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card">
			<h2><?php esc_html_e( 'Saved state and overwrites', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Generation uses the most recently saved Bricks data captured for the current document. Unsaved editor changes are not included. If the saved data changes before apply, the plugin asks for a new proposal or explicit permission to overwrite the latest save. Applying changes updates the saved document; refresh the Bricks editor to load it.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card">
			<h2><?php esc_html_e( 'AI provider and costs', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'A configured third-party AI provider receives your prompt, relevant saved Bricks document data, available read-only page and design context, and any reference image you attach when you generate a proposal. Recognized page-wide requests make a separate AI request to plan the design. An attached reference image is analyzed in another request. Validation retries can add further calls. These requests may take longer or incur additional provider charges. Free tiers, pricing, quotas, data handling, and availability depend on the provider, model, and account selected. Review the applicable provider terms before sending sensitive information.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'WordPress, Bricks, Connectors, AI models, and other site software may change, become unavailable, or behave differently after updates. MJC Designs does not guarantee uninterrupted availability, compatibility, quota, output accuracy, accessibility, or legal compliance. Providers may charge for requests even when no usable proposal is returned or you select Stop generating after a provider call begins; usage reports are not billing statements.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card">
			<h2><?php esc_html_e( 'Storage and retention', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Up to 100 recent chat messages per user and document are stored in WordPress until replaced, cleared, erased, or the plugin is uninstalled. Clear data deletes your private proposal, preview, recovery, and chat records for the open page, then resets its captured version, current prompt, and attached image in the editor. It does not change the saved Bricks page or other users’ records. A temporary Stop marker lasts up to 15 minutes after the latest stop. Temporary private previews otherwise expire after one hour. Private proposal records are normally cleaned up after 30 days. Recovery backups are otherwise available for up to 30 days if the saved page still matches the applied result; a successful restore marks its backup used and attempts removal. WordPress cleanup may run later if the site has no traffic. Site backups and server logs follow your site’s own retention settings.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
		</section>
		<section class="mjc-proposal-subpage-card">
			<h2><?php esc_html_e( 'License, warranty, and liability', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'The plugin is provided under GPL-2.0-or-later. These usage notes do not replace the license or the selected AI provider’s terms. MJC Designs develops this integration independently; it is not affiliated with or endorsed by Bricks Builder or its developers.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'To the extent permitted by applicable law, MJC Designs provides the plugin as is and as available, without express or implied warranties, including warranties of merchantability or fitness for a particular purpose. There is no promise that the plugin or AI output will be error-free, complete, secure, or suitable for your intended use.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><?php esc_html_e( 'The GPL license sets out the applicable limitations of liability, including for data loss and failures to work with other software, subject to applicable law and any separate written agreement. Nothing in these usage notes excludes or limits rights, warranties, or liability that cannot lawfully be excluded or limited, restricts your GPL rights, or promises immunity from claims.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<p><a href="<?php echo esc_url( MJCDESIGNS_AI_PROPOSAL_STUDIO_URL . 'LICENSE.txt' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the bundled GPL license', 'mjcdesigns-ai-proposal-studio' ); ?></a></p>
		</section>
		<?php
		self::close_page();
	}

	public static function render_faq() {
		self::open_page(
			'faq',
			__( 'MJC DESIGNS · HELP', 'mjcdesigns-ai-proposal-studio' ),
			__( 'Frequently Asked Questions', 'mjcdesigns-ai-proposal-studio' ),
			__( 'The essentials for setting up, reviewing, and applying your designs.', 'mjcdesigns-ai-proposal-studio' )
		);
		$faqs = array(
			array(
				__( 'What do I need to get started?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Configure a compatible AI provider in WordPress Settings → Connectors and enable the required Bricks AI abilities listed on the Capabilities page. Then open the Bricks editor and choose a model in the panel.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Why do I need to capture the latest saved version?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Capture gives the AI a saved version of your page to work from. It does not save unsaved editor changes. Save in Bricks first if you want those changes included, then capture again.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Does generating a proposal change my page?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'No. Review the private preview and select Changes for a saved-to-proposed comparison, without another AI request. Use the category buttons to filter the recorded changes. Multiple settings changed on one element appear in one expandable entry. Both are available until Apply, Reject, or preview expiry. Your page changes only after confirmed Apply. No effective changes means no preview.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'How can I use a reference image?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Attach or drop one JPG, PNG, or WebP image up to 5 MB into the prompt area, using an image-capable model. Explain whether you want a close match, inspiration, or a change to one pictured area. The image is guidance only; it is not added to your page or Media Library.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Can I stop a generation?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Yes. Select Stop generating while the AI is working. Your prompt, reference image, and captured page remain ready to retry. Once WordPress confirms the stop, no further calls or proposal are made for that request. A provider call already in progress may still finish and count toward usage. The panel reports if WordPress cannot confirm cancellation.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Who can view a preview, and how long is it available?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Only the signed-in creator can view the preview, while they can still edit the source page. Previews expire after one hour. Apply or Reject normally removes them sooner; if removal fails, the plugin reports the problem and the preview remains protected by its expiry. Generate a new proposal if its preview is no longer available.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'What if I save more changes before applying?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'The plugin detects when the saved page differs from the captured version. You can cancel, capture again, and generate a fresh proposal, or explicitly confirm overwriting the latest saved page with the reviewed proposal.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'What happens after I apply a proposal?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Click Refresh page to load the saved design in Bricks. Restore previous saved design is available for up to 30 days while the saved page matches the applied result. A successful restore uses the backup once and offers Refresh page to load the restored design.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Is my history saved, and how do I clear it?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'WordPress keeps up to 100 recent chat and Activity messages for each user and page. A separate chat-save notice explains a failure and offers a retry without changing a proposal. Clear data removes your history, private proposals, previews, and recovery backups for that page, plus the current capture, prompt, and attachment. It does not change the saved page. Deleted backups cannot be restored.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Where can I read error details and AI usage?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Open Activity from the panel header or an error’s View in Activity link for full details. Expand AI usage beneath a result or an Activity error to see the request breakdown when available.', 'mjcdesigns-ai-proposal-studio' ),
			),
			array(
				__( 'Does AI generation cost money?', 'mjcdesigns-ai-proposal-studio' ),
				__( 'Charges depend on your provider, model, and account. One generation can involve several AI requests. Check your provider’s pricing; the plugin’s usage report shows reported tokens, not a billing total.', 'mjcdesigns-ai-proposal-studio' ),
			),
		);
		?>
		<section class="mjc-proposal-subpage-card mjc-proposal-subpage-card-wide mjc-proposal-faq-card">
			<h2><?php esc_html_e( 'Common questions', 'mjcdesigns-ai-proposal-studio' ); ?></h2>
			<p><?php esc_html_e( 'Choose a question to read the answer.', 'mjcdesigns-ai-proposal-studio' ); ?></p>
			<div class="mjc-proposal-faq-list">
				<?php foreach ( $faqs as $index => $faq ) : ?>
					<details class="mjc-proposal-faq-item"
					<?php
					if ( 0 === $index ) :
						?>
						open
					<?php endif; ?>><summary><?php echo esc_html( $faq[0] ); ?><span aria-hidden="true"></span></summary><div class="mjc-proposal-faq-answer"><p><?php echo esc_html( $faq[1] ); ?></p></div></details>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
		self::close_page();
	}
}
