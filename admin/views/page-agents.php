<?php
/**
 * Online Agents view.
 *
 * @package SmartChat
 * @var WP_User[] $agents       All agent users.
 * @var int[]     $online_ids   IDs of online agents.
 * @var array     $online_agents Online agent status rows.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Index online data by agent_id.
$smartchat_online_data = array();
foreach ( $online_agents as $smartchat_online_agent ) {
	$smartchat_online_data[ $smartchat_online_agent->agent_id ] = $smartchat_online_agent;
}
?>
<div class="wrap smartchat-wrap">
	<div class="smartchat-agents-header">
		<div>
			<h1><?php esc_html_e( 'Agents', 'smartcode-live-chat' ); ?></h1>
			<p>
				<strong><?php echo esc_html( count( $online_ids ) ); ?></strong>
				<?php esc_html_e( 'agents currently online (excluding you).', 'smartcode-live-chat' ); ?>
				<button class="button" onclick="location.reload();"><?php esc_html_e( 'Refresh', 'smartcode-live-chat' ); ?></button>
			</p>
		</div>
		<?php do_action( 'smartchat_agents_page_header' ); ?>
	</div>

	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Agent', 'smartcode-live-chat' ); ?></th>
				<th><?php esc_html_e( 'Email', 'smartcode-live-chat' ); ?></th>
				<th><?php esc_html_e( 'Status', 'smartcode-live-chat' ); ?></th>
				<th><?php esc_html_e( 'Current Chat', 'smartcode-live-chat' ); ?></th>
				<th><?php esc_html_e( 'Last Seen', 'smartcode-live-chat' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $agents as $smartchat_agent ) : ?>
				<?php
				$smartchat_is_online = in_array( $smartchat_agent->ID, $online_ids, false );
				$smartchat_online_row = $smartchat_online_data[ $smartchat_agent->ID ] ?? null;
				?>
				<tr>
					<td><?php echo esc_html( $smartchat_agent->display_name ); ?></td>
					<td><?php echo esc_html( $smartchat_agent->user_email ); ?></td>
					<td>
						<?php if ( $smartchat_is_online && $smartchat_online_row && $smartchat_online_row->is_chatting ) : ?>
							<span class="sc-badge sc-badge-chatting"><?php esc_html_e( 'In Chat', 'smartcode-live-chat' ); ?></span>
						<?php elseif ( $smartchat_is_online ) : ?>
							<span class="sc-badge sc-badge-online"><?php esc_html_e( 'Online', 'smartcode-live-chat' ); ?></span>
						<?php else : ?>
							<span class="sc-badge sc-badge-offline"><?php esc_html_e( 'Offline', 'smartcode-live-chat' ); ?></span>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $smartchat_online_row && $smartchat_online_row->current_chat_id ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=smartchat-history&view_chat=' . $smartchat_online_row->current_chat_id ), 'smartchat_view_chat' ) ); ?>">
								#<?php echo esc_html( $smartchat_online_row->current_chat_id ); ?>
							</a>
						<?php else : ?>
							&mdash;
						<?php endif; ?>
					</td>
					<td><?php echo $smartchat_online_row ? esc_html( get_date_from_gmt( $smartchat_online_row->last_seen ) ) : '&mdash;'; ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
