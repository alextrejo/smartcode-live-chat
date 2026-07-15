<?php
/**
 * Welcome / Getting Started view.
 *
 * Shown once after plugin activation to walk the administrator through setup.
 *
 * @package SmartChat
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smartchat_users_url     = admin_url( 'user-new.php' );
$smartchat_settings_url  = admin_url( 'admin.php?page=smartchat-settings' );
$smartchat_dashboard_url = admin_url( 'admin.php?page=smartchat' );
?>
<div class="wrap smartchat-wrap">

	<div class="sc-welcome-hero">
		<span class="dashicons dashicons-format-chat sc-welcome-icon"></span>
		<h1><?php esc_html_e( 'Welcome to Smart Chat!', 'smartcode-live-chat' ); ?></h1>
		<p class="sc-welcome-subtitle">
			<?php esc_html_e( "You're just a few minutes away from connecting your visitors with your team in real time. Follow the steps below to get up and running.", 'smartcode-live-chat' ); ?>
		</p>
	</div>

	<div class="sc-welcome-steps">

		<!-- Step 1 -->
		<div class="sc-welcome-step">
			<div class="sc-step-number">1</div>
			<div class="sc-step-body">
				<h2><?php esc_html_e( 'Create Agent Accounts', 'smartcode-live-chat' ); ?></h2>
				<p>
					<?php esc_html_e( 'Agents are the people who will respond to chats. Create a WordPress user for each agent and assign them the', 'smartcode-live-chat' ); ?>
					<strong><?php esc_html_e( 'Chat Agent', 'smartcode-live-chat' ); ?></strong>
					<?php esc_html_e( 'role. Agents can log in, go online, accept incoming chats, and view their own chat history.', 'smartcode-live-chat' ); ?>
				</p>
				<a href="<?php echo esc_url( $smartchat_users_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Add New User', 'smartcode-live-chat' ); ?>
				</a>
			</div>
		</div>

		<!-- Step 2 -->
		<div class="sc-welcome-step">
			<div class="sc-step-number">2</div>
			<div class="sc-step-body">
				<h2><?php esc_html_e( 'Create a Manager Account', 'smartcode-live-chat' ); ?></h2>
				<p>
					<?php esc_html_e( 'Managers oversee the team. They can monitor the live queue, see which agents are online, view all chat history, and access reports. Assign the', 'smartcode-live-chat' ); ?>
					<strong><?php esc_html_e( 'Chat Manager', 'smartcode-live-chat' ); ?></strong>
					<?php esc_html_e( 'role to a trusted team member — or to yourself.', 'smartcode-live-chat' ); ?>
				</p>
				<p class="sc-step-note">
					<span class="dashicons dashicons-info-outline"></span>
					<?php esc_html_e( 'WordPress administrators automatically have full access to all Smart Chat pages and do not need to be assigned a role.', 'smartcode-live-chat' ); ?>
				</p>
				<a href="<?php echo esc_url( $smartchat_users_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Add New User', 'smartcode-live-chat' ); ?>
				</a>
			</div>
		</div>

		<!-- Step 3 -->
		<div class="sc-welcome-step">
			<div class="sc-step-number">3</div>
			<div class="sc-step-body">
				<h2><?php esc_html_e( 'Customize Your Chat Widget', 'smartcode-live-chat' ); ?></h2>
				<p>
					<?php esc_html_e( 'Tailor the chat experience to match your brand and workflow. In Settings you can:', 'smartcode-live-chat' ); ?>
				</p>
				<ul class="sc-step-list">
					<li><?php esc_html_e( 'Set the welcome message visitors see when they open the chat', 'smartcode-live-chat' ); ?></li>
					<li><?php esc_html_e( 'Set the offline message shown when no agents are available', 'smartcode-live-chat' ); ?></li>
					<li><?php esc_html_e( 'Choose where the chat widget appears (all pages or specific pages)', 'smartcode-live-chat' ); ?></li>
					<li><?php esc_html_e( 'Configure which email addresses receive offline messages', 'smartcode-live-chat' ); ?></li>
					<li><?php esc_html_e( 'Position the widget in the bottom-left or bottom-right corner', 'smartcode-live-chat' ); ?></li>
				</ul>
				<a href="<?php echo esc_url( $smartchat_settings_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Go to Settings', 'smartcode-live-chat' ); ?>
				</a>
			</div>
		</div>

		<!-- Step 4 -->
		<div class="sc-welcome-step sc-welcome-step-done">
			<div class="sc-step-number sc-step-check">
				<span class="dashicons dashicons-yes"></span>
			</div>
			<div class="sc-step-body">
				<h2><?php esc_html_e( "You're All Set!", 'smartcode-live-chat' ); ?></h2>
				<p>
					<?php esc_html_e( 'Smart Chat is active and the widget is already live on your site. Have an agent log in, go online from their dashboard, and try sending yourself a test message.', 'smartcode-live-chat' ); ?>
				</p>
				<p>
					<?php esc_html_e( 'As chats come in you will find transcripts, ratings, and performance reports inside the Smart Chat menu. Good luck!', 'smartcode-live-chat' ); ?>
				</p>
				<a href="<?php echo esc_url( $smartchat_dashboard_url ); ?>" class="button button-primary">
					<?php esc_html_e( 'Go to My Dashboard', 'smartcode-live-chat' ); ?>
				</a>
				<a href="<?php echo esc_url( $smartchat_settings_url ); ?>" class="button" style="margin-left:8px;">
					<?php esc_html_e( 'Open Settings', 'smartcode-live-chat' ); ?>
				</a>
			</div>
		</div>

	</div><!-- /.sc-welcome-steps -->

</div><!-- /.wrap -->
