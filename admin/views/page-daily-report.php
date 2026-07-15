<?php
/**
 * Daily Report view.
 *
 * @package SmartChat
 * @var string     $date         Date (YYYY-MM-DD).
 * @var array      $chats        Chat rows for the day.
 * @var array      $agent_stats  Stats indexed by agent_id.
 * @var WP_User[]  $agents       All agents.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$smartchat_display_date = date_i18n( get_option( 'date_format' ), strtotime( $date ) );
?>
<div class="wrap smartchat-wrap">
	<h1><?php esc_html_e( 'Daily Chat Report', 'smartcode-live-chat' ); ?></h1>

	<form method="get">
		<input type="hidden" name="page" value="smartchat-reports">
		<?php wp_nonce_field( 'smartchat_daily_report_filter' ); ?>
		<label for="sc-report-date"><?php esc_html_e( 'Date:', 'smartcode-live-chat' ); ?></label>
		<input type="date" id="sc-report-date" name="report_date" value="<?php echo esc_attr( $date ); ?>">
		<button class="button" type="submit"><?php esc_html_e( 'View', 'smartcode-live-chat' ); ?></button>
	</form>

	<h2>
	<?php
	/* translators: Reports Date */
	echo esc_html( sprintf( __( 'Report for %s', 'smartcode-live-chat' ), $smartchat_display_date ) );
	?>
	</h2>

	<!-- Summary stats -->
	<?php
	$smartchat_total_chats    = count( $chats );
	$smartchat_abandoned      = 0;
	$smartchat_cancelled	  =0;
	$smartchat_total_duration = 0;
	foreach ( $chats as $smartchat_chat_summary ) {
		if ( $smartchat_chat_summary->status == 'abandoned' ) {
			$smartchat_abandoned++;
		}
		if ( $smartchat_chat_summary->status == 'cancelled' ) {
			$smartchat_cancelled++;
		}
		$smartchat_total_duration += (int) $smartchat_chat_summary->duration_seconds;
	}
	$smartchat_avg_duration = $smartchat_total_chats ? round( $smartchat_total_duration / $smartchat_total_chats ) : 0;
	?>
	<div class="sc-summary-cards">
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_total_chats ); ?></strong>
			<span><?php esc_html_e( 'Total Chats', 'smartcode-live-chat' ); ?></span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_abandoned ); ?></strong>
			<span><?php esc_html_e( 'Abandoned', 'smartcode-live-chat' ); ?></span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_cancelled ); ?></strong>
			<span><?php esc_html_e( 'Cancelled', 'smartcode-live-chat' ); ?></span>
		</div>
		<div class="sc-card">
			<strong>
				<?php
				$smartchat_avg_duration_minutes = floor( $smartchat_avg_duration / 60 );
				$smartchat_avg_duration_seconds = $smartchat_avg_duration % 60;
				echo esc_html( sprintf( '%dm %ds', $smartchat_avg_duration_minutes, $smartchat_avg_duration_seconds ) );
				?>
			</strong>
			<span><?php esc_html_e( 'Avg Duration', 'smartcode-live-chat' ); ?></span>
		</div>
	</div>

	<!-- Per-agent stats -->
	<h3><?php esc_html_e( 'Agent Statistics', 'smartcode-live-chat' ); ?></h3>
	<?php if ( empty( $agent_stats ) ) : ?>
		<p><?php esc_html_e( 'No agent data for this date.', 'smartcode-live-chat' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Agent', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Chats', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Abandoned', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Avg First Response', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Avg Duration', 'smartcode-live-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $agent_stats as $smartchat_agent_stat ) : ?>
					<?php
					$smartchat_agent    = get_user_by( 'id', $smartchat_agent_stat->agent_id );
					$smartchat_name     = $smartchat_agent ? $smartchat_agent->display_name : '#' . $smartchat_agent_stat->agent_id;
					$smartchat_frt      = $smartchat_agent_stat->avg_first_response_sec ? round( $smartchat_agent_stat->avg_first_response_sec ) . 's' : '—';
					$smartchat_duration = $smartchat_agent_stat->avg_duration_sec ? floor( $smartchat_agent_stat->avg_duration_sec / 60 ) . 'm ' . ( round( $smartchat_agent_stat->avg_duration_sec ) % 60 ) . 's' : '—';
					?>
					<tr>
						<td><?php echo esc_html( $smartchat_name ); ?></td>
						<td><?php echo esc_html( $smartchat_agent_stat->total_chats ); ?></td>
						<td><?php echo esc_html( $smartchat_agent_stat->abandoned_chats ); ?></td>
						<td><?php echo esc_html( $smartchat_frt ); ?></td>
						<td><?php echo esc_html( $smartchat_duration ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<!-- Chat list -->
	<h3><?php esc_html_e( 'Chats', 'smartcode-live-chat' ); ?></h3>
	<?php if ( empty( $chats ) ) : ?>
		<p><?php esc_html_e( 'No chats for this date.', 'smartcode-live-chat' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th>#</th>
					<th><?php esc_html_e( 'Customer', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Agent', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Started', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Duration', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Status', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Transcript', 'smartcode-live-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $chats as $smartchat_chat ) : ?>
					<?php
					$smartchat_agent_user = get_user_by( 'id', $smartchat_chat->agent_id );
					$smartchat_agent_name = $smartchat_agent_user ? $smartchat_agent_user->display_name : '—';
					$smartchat_mins       = $smartchat_chat->duration_seconds ? floor( $smartchat_chat->duration_seconds / 60 ) : 0;
					$smartchat_secs       = $smartchat_chat->duration_seconds ? $smartchat_chat->duration_seconds % 60 : 0;
					?>
					<tr>
						<td><?php echo esc_html( $smartchat_chat->chat_id ?? '&mdash;' ); ?></td>
						<td>
							<?php echo esc_html( $smartchat_chat->customer_name ); ?>
							<br><small><?php echo esc_html( $smartchat_chat->customer_email ); ?></small>
						</td>
						<td><?php echo esc_html( $smartchat_agent_name ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $smartchat_chat->chat_started ) ); ?></td>
						<td>
							<?php echo $smartchat_chat->duration_seconds ? esc_html( $smartchat_mins . 'm ' . $smartchat_secs . 's' ) : '&mdash;'; ?>
						</td>
						<td><?php echo esc_html( ucfirst( $smartchat_chat->status ) ); ?></td>
						<td>
						<?php
						if($smartchat_chat->chat_id){
						?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=smartchat-history&view_chat=' . $smartchat_chat->chat_id ), 'smartchat_view_chat' ) ); ?>">
								<?php esc_html_e( 'View', 'smartcode-live-chat' ); ?>
							</a>
						<?php
						}else{
							echo '&mdash;';
						}
						?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
