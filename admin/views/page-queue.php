<?php
/**
 * Chat Queue view.
 *
 * @package SmartChat
 * @var array $queue Queue rows.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap smartchat-wrap">
	<h1><?php esc_html_e( 'Chat Queue', 'smartcode-live-chat' ); ?></h1>
	<p>
		<button class="button" onclick="location.reload();"><?php esc_html_e( 'Refresh', 'smartcode-live-chat' ); ?></button>
	</p>

	<?php if ( empty( $queue ) ) : ?>
		<p><?php esc_html_e( 'Queue is empty.', 'smartcode-live-chat' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Position', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Customer', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Email', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Phone', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Waiting Since', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Wait Time', 'smartcode-live-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$smartcode_live_chat_pos = 1;
				foreach ( $queue as $smartcode_live_chat_row ) :
					$smartcode_live_chat_wait = human_time_diff( strtotime( $smartcode_live_chat_row->date_added ), time() );
					?>
					<tr>
						<td><?php echo esc_html( $smartcode_live_chat_pos++ ); ?></td>
						<td><?php echo esc_html( $smartcode_live_chat_row->name ); ?></td>
						<td><?php echo esc_html( $smartcode_live_chat_row->email ); ?></td>
						<td><?php echo esc_html( $smartcode_live_chat_row->phone ?: '—' ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $smartcode_live_chat_row->date_added ) ); ?></td>
						<td><?php echo esc_html( $smartcode_live_chat_wait ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
