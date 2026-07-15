<?php
/**
 * Chat Transcript partial.
 *
 * @package SmartChat
 * @var object $chat       Chat log row.
 * @var array  $transcript Message rows.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! $chat ) {
	echo '<div class="wrap"><p>' . esc_html__( 'Chat not found.', 'smartcode-live-chat' ) . '</p></div>';
	return;
}

$smartchat_customer   = SmartChat_DB::get_customer( $chat->customer_id );
$smartchat_agent_user = get_user_by( 'id', $chat->agent_id );
// Agents return to their own dashboard; managers return to chat history.
$smartchat_back_url = SmartChat_Roles::current_user_is_manager()
	? admin_url( 'admin.php?page=smartchat-history' )
	: admin_url( 'admin.php?page=smartchat' );
?>
<div class="wrap smartchat-wrap">
	<h1>
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: chat ID */
				__( 'Chat Transcript #%d', 'smartcode-live-chat' ),
				$chat->chat_id
			)
		);
		?>
	</h1>
	<p><a href="<?php echo esc_url( $smartchat_back_url ); ?>">&larr; <?php esc_html_e( 'Back to History', 'smartcode-live-chat' ); ?></a></p>

	<table class="form-table sc-chat-meta">
		<tr>
			<th><?php esc_html_e( 'Customer', 'smartcode-live-chat' ); ?></th>
			<td>
				<?php echo $smartchat_customer ? esc_html( $smartchat_customer->name . ' <' . $smartchat_customer->email . '>' ) : '—'; ?>
			</td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Agent', 'smartcode-live-chat' ); ?></th>
			<td><?php echo $smartchat_agent_user ? esc_html( $smartchat_agent_user->display_name ) : '—'; ?></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Started', 'smartcode-live-chat' ); ?></th>
			<td><?php echo esc_html( get_date_from_gmt( $chat->chat_started ) ); ?></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Ended', 'smartcode-live-chat' ); ?></th>
			<td><?php echo $chat->chat_ended ? esc_html( get_date_from_gmt( $chat->chat_ended ) ) : '—'; ?></td>
		</tr>
		<tr>
			<th><?php esc_html_e( 'Duration', 'smartcode-live-chat' ); ?></th>
			<td>
				<?php
				if ( $chat->duration_seconds ) {
					$m = floor( $chat->duration_seconds / 60 );
					$s = $chat->duration_seconds % 60;
					echo esc_html( $m . 'm ' . $s . 's' );
				} else {
					echo '&mdash;';
				}
				?>
			</td>
		</tr>
		<?php do_action( 'smartchat_transcript_meta_rows', $chat ); ?>
	</table>

	<div class="sc-transcript">
		<?php if ( empty( $transcript ) ) : ?>
			<p><?php esc_html_e( 'No messages in this chat.', 'smartcode-live-chat' ); ?></p>
		<?php else : ?>
			<?php foreach ( $transcript as $smartchat_msg ) : ?>
				<div class="sc-transcript-msg sc-msg-<?php echo esc_attr( $smartchat_msg->sender ); ?>">
					<div class="sc-msg-meta">
						<strong>
							<?php
							if ( 'agent' === $smartchat_msg->sender ) {
								echo $smartchat_agent_user ? esc_html( $smartchat_agent_user->display_name ) : esc_html__( 'Agent', 'smartcode-live-chat' );
							} else {
								echo $smartchat_customer ? esc_html( $smartchat_customer->name ) : esc_html__( 'Customer', 'smartcode-live-chat' );
							}
							?>
						</strong>
						<span class="sc-msg-time"><?php echo esc_html( get_date_from_gmt( $smartchat_msg->created_at ) ); ?></span>
					</div>
					<div class="sc-msg-body"><?php echo esc_html( $smartchat_msg->message ); ?></div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>
	</div>
</div>
