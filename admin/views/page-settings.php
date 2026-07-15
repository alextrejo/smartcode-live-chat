<?php
/**
 * Settings page view.
 *
 * @package SmartChat
 * @var array     $settings Current settings.
 * @var WP_Post[] $pages    All pages for selection.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smartchat-wrap">
	<h1><?php esc_html_e( 'Smart Chat Settings', 'smartcode-live-chat' ); ?></h1>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="smartchat_save_settings">
		<?php wp_nonce_field( 'smartchat_settings_save' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="sc-position"><?php esc_html_e( 'Chat Box Position', 'smartcode-live-chat' ); ?></label>
				</th>
				<td>
					<select id="sc-position" name="position">
						<option value="bottom-right" <?php selected( $settings['position'], 'bottom-right' ); ?>>
							<?php esc_html_e( 'Bottom Right', 'smartcode-live-chat' ); ?>
						</option>
						<option value="bottom-left" <?php selected( $settings['position'], 'bottom-left' ); ?>>
							<?php esc_html_e( 'Bottom Left', 'smartcode-live-chat' ); ?>
						</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="sc-primary-color"><?php esc_html_e( 'Chat Primary Color', 'smartcode-live-chat' ); ?></label>
				</th>
				<td>
					<input type="color" id="sc-primary-color" name="primary_color"
						value="<?php echo esc_attr( $settings['primary_color'] ?? '#2563eb' ); ?>">
					<button type="button" class="button sc-color-reset"
						data-default="#2563eb"
						data-target="sc-primary-color">
						<?php esc_html_e( 'Reset to default', 'smartcode-live-chat' ); ?>
					</button>
					<p class="description"><?php esc_html_e( 'Controls the header, bubble, buttons and link color of the chat widget.', 'smartcode-live-chat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="sc-welcome"><?php esc_html_e( 'Welcome Message', 'smartcode-live-chat' ); ?></label>
				</th>
				<td>
					<textarea id="sc-welcome" name="welcome_message" rows="3" class="large-text"><?php echo esc_textarea( $settings['welcome_message'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Shown as placeholder text in the message box when starting a chat.', 'smartcode-live-chat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="sc-offline"><?php esc_html_e( 'Offline Message', 'smartcode-live-chat' ); ?></label>
				</th>
				<td>
					<textarea id="sc-offline" name="offline_message" rows="3" class="large-text"><?php echo esc_textarea( $settings['offline_message'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Shown when no agents are online.', 'smartcode-live-chat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="sc-emails"><?php esc_html_e( 'Offline Email Recipients', 'smartcode-live-chat' ); ?></label>
				</th>
				<td>
					<textarea id="sc-emails" name="email_recipients" rows="4" class="large-text"><?php echo esc_textarea( $settings['email_recipients'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One email address per line. These will receive messages when no agent is online.', 'smartcode-live-chat' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Show Chat Box On', 'smartcode-live-chat' ); ?></th>
				<td>
					<label>
						<input type="radio" name="show_on" value="all" <?php checked( $settings['show_on'], 'all' ); ?>>
						<?php esc_html_e( 'All pages', 'smartcode-live-chat' ); ?>
					</label>
					<br>
					<label>
						<input type="radio" name="show_on" value="selected" <?php checked( $settings['show_on'], 'selected' ); ?>>
						<?php esc_html_e( 'Selected pages only', 'smartcode-live-chat' ); ?>
					</label>

					<div id="sc-page-list" style="<?php echo 'selected' === $settings['show_on'] ? '' : 'display:none;'; ?> margin-top:10px;">
						<?php foreach ( $pages as $page ) : ?>
							<label style="display:block; margin-bottom:4px;">
								<input type="checkbox"
									name="selected_pages[]"
									value="<?php echo esc_attr( $page->ID ); ?>"
									<?php checked( in_array( $page->ID, array_map( 'intval', $settings['selected_pages'] ), true ) ); ?>>
								<?php echo esc_html( $page->post_title ); ?>
							</label>
						<?php endforeach; ?>
					</div>

				</td>
			</tr>
		</table>

		<?php do_action( 'smartchat_settings_fields', $settings ); ?>

		<?php submit_button( __( 'Save Settings', 'smartcode-live-chat' ) ); ?>
	</form>
</div>
