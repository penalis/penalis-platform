<?php
/**
 * Class autoloader shared by the plugin and PHP test runner.
 *
 * @package Penalis_Platform
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load a Penalis_ class from the bundled class map.
 *
 * @param string $class_name Class name.
 * @return void
 */
function penalis_platform_autoload( $class_name ) {
	if ( 0 !== strpos( $class_name, 'Penalis_' ) ) {
		return;
	}

	static $class_map = array(
		'access-control'            => 'account/class-access-control.php',
		'account-status'            => 'account/class-account-status.php',
		'activator'                 => 'core/class-activator.php',
		'admin-dashboard-widget'    => 'admin/class-admin-dashboard-widget.php',
		'admin-overview'            => 'admin/class-admin-overview.php',
		'admin-writers'             => 'admin/class-admin-writers.php',
		'admin'                     => 'admin/class-admin.php',
		'analytics'                 => 'admin/class-analytics.php',
		'article-share'             => 'community/class-article-share.php',
		'article-takedown'          => 'editorial/class-article-takedown.php',
		'author-archive'            => 'community/class-author-archive.php',
		'author-history'            => 'account/class-author-history.php',
		'authors'                   => 'community/class-authors.php',
		'avatar-cli'                => 'blog-utils/class-avatar-cli.php',
		'avatar'                    => 'blog-utils/class-avatar.php',
		'config'                    => 'core/class-config.php',
		'daily-quote-reactions'     => 'community/class-daily-quote-reactions.php',
		'daily-quotes-admin'        => 'admin/class-daily-quotes-admin.php',
		'daily-quotes'              => 'community/class-daily-quotes.php',
		'dashboard'                 => 'community/class-dashboard.php',
		'datetime'                  => 'core/class-datetime.php',
		'deactivator'               => 'core/class-deactivator.php',
		'default-thumbnail'         => 'blog-utils/class-default-thumbnail.php',
		'editorial-admin'           => 'admin/class-editorial-admin.php',
		'editorial-links'           => 'editorial/class-editorial-links.php',
		'editorial-notifications'   => 'editorial/class-editorial-notifications.php',
		'editorial-policy'          => 'editorial/class-editorial-policy.php',
		'editorial-workflow'        => 'editorial/class-editorial-workflow.php',
		'email-change'              => 'account/class-email-change.php',
		'email-log-admin'           => 'email/class-email-log-admin.php',
		'email-log'                 => 'email/class-email-log.php',
		'email-settings'            => 'email/class-email-settings.php',
		'email-template'            => 'email/class-email-template.php',
		'emails'                    => 'email/class-emails.php',
		'legacy-activation'         => 'account/class-legacy-activation.php',
		'media-usage'               => 'editorial/class-media-usage.php',
		'otp'                       => 'account/class-otp.php',
		'password-reset'            => 'account/class-password-reset.php',
		'plugin'                    => 'core/class-plugin.php',
		'policy'                    => 'core/class-policy.php',
		'rate-limiter'              => 'core/class-rate-limiter.php',
		'reactions'                 => 'blog-utils/class-reactions.php',
		'registration'              => 'account/class-registration.php',
		'rest-account-controller'   => 'rest/class-rest-account-controller.php',
		'rest-api'                  => 'rest/class-rest-api.php',
		'rest-articles-controller'  => 'rest/class-rest-articles-controller.php',
		'rest-auth-controller'      => 'rest/class-rest-auth-controller.php',
		'rest-community-controller' => 'rest/class-rest-community-controller.php',
		'rest-media-controller'     => 'rest/class-rest-media-controller.php',
		'rest-serializers'          => 'rest/class-rest-serializers.php',
		'revisions'                 => 'editorial/class-revisions.php',
		'roles'                     => 'core/class-roles.php',
		'settings-account'          => 'settings/class-settings-account.php',
		'settings-article-display'  => 'settings/class-settings-article-display.php',
		'settings-data'             => 'settings/class-settings-data.php',
		'settings-panels'           => 'settings/class-settings-panels.php',
		'settings-security'         => 'settings/class-settings-security.php',
		'settings'                  => 'settings/class-settings.php',
		'toc'                       => 'blog-utils/class-toc.php',
		'turnstile'                 => 'account/class-turnstile.php',
		'username-change'           => 'account/class-username-change.php',
		'views'                     => 'blog-utils/class-views.php',
		'writer-guide'              => 'community/class-writer-guide.php',
		'writer-recap'              => 'community/class-writer-recap.php',
	);

	$slug = strtolower( str_replace( '_', '-', substr( $class_name, strlen( 'Penalis_' ) ) ) );
	if ( ! isset( $class_map[ $slug ] ) ) {
		return;
	}

	$file = __DIR__ . '/' . $class_map[ $slug ];
	if ( is_readable( $file ) ) {
		require_once $file;
	}
}
