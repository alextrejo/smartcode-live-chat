<?php
/**
 * Chat Overview view.
 *
 * @package SmartChat
 * @var object $stats     Aggregated stats row.
 * @var string $date_from Period start date.
 * @var string $date_to   Period end date.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format seconds as «Xm Ys» or «—».
 */
function smartchat_overview_format_seconds( $secs ): string {
	if ( ! $secs ) return '—';
	$secs = (int) round( $secs );
	return floor( $secs / 60 ) . 'm ' . ( $secs % 60 ) . 's';
}

$smartchat_total         = (int) ( $stats->total_chats + $stats->cancelled_chats              ?? 0 );
$smartchat_completed     = (int) ( $stats->completed_chats           ?? 0 );
$smartchat_abandoned     = (int) ( $stats->abandoned_chats           ?? 0 );
$smartchat_cancelled	 = (int) ( $stats->cancelled_chats			 ?? 0 );
$smartchat_rated         = (int) ( $stats->rated_chats               ?? 0 );
$smartchat_pct_completed = $smartchat_total ? round( $smartchat_completed / $smartchat_total * 100 ) : 0;
$smartchat_pct_abandoned = $smartchat_total ? round( $smartchat_abandoned / $smartchat_total * 100 ) : 0;
$smartchat_pct_cancelled = $smartchat_total ? round( $smartchat_cancelled / $smartchat_total * 100 ) : 0;
?>
<div class="wrap smartchat-wrap">
	<h1><?php esc_html_e( 'Chat Overview', 'smartcode-live-chat' ); ?></h1>

	<!-- Date range picker -->
	<form method="get" class="sc-filter-form">
		<input type="hidden" name="page" value="smartchat-chat-overview">
		<?php wp_nonce_field( 'smartchat_chat_overview_filter' ); ?>

		<label><?php esc_html_e( 'From:', 'smartcode-live-chat' ); ?>
			<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>">
		</label>
		<label><?php esc_html_e( 'To:', 'smartcode-live-chat' ); ?>
			<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>">
		</label>

		<button class="button" type="submit"><?php esc_html_e( 'Apply', 'smartcode-live-chat' ); ?></button>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartchat-chat-overview' ) ); ?>" class="button">
			<?php esc_html_e( 'Reset', 'smartcode-live-chat' ); ?>
		</a>
	</form>

	<p class="sc-period-label">
		<?php
		echo esc_html(
			sprintf(
				/* translators: 1: from date, 2: to date */
				__( 'Showing data from %1$s to %2$s', 'smartcode-live-chat' ),
				date_i18n( get_option( 'date_format' ), strtotime( $date_from ) ),
				date_i18n( get_option( 'date_format' ), strtotime( $date_to ) )
			)
		);
		?>
	</p>

	<!-- Summary cards -->
	<div class="sc-summary-cards">
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_total ); ?></strong>
			<span><?php esc_html_e( 'Total Chats', 'smartcode-live-chat' ); ?></span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_completed ); ?></strong>
			<span>
			<?php
			/* translators: %d is a percentage of completed chats. */
			echo esc_html( sprintf( __( 'Completed (%d%%)', 'smartcode-live-chat' ), $smartchat_pct_completed ) );
			?>
			</span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_abandoned ); ?></strong>
			<span>
			<?php
			/* translators: percentage of abandoned chats */
			echo esc_html( sprintf( __( 'Abandoned (%d%%)', 'smartcode-live-chat' ), $smartchat_pct_abandoned ) );
			?>
			</span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( $smartchat_cancelled ); ?></strong>
			<span>
			<?php
			/* translators: percentage of cancelled chats */
			echo esc_html( sprintf( __( 'Cancelled (%d%%)', 'smartcode-live-chat' ), $smartchat_pct_cancelled ) );
			?>
			</span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( smartchat_overview_format_seconds( $stats->avg_duration_sec ?? 0 ) ); ?></strong>
			<span><?php esc_html_e( 'Avg Duration', 'smartcode-live-chat' ); ?></span>
		</div>
		<div class="sc-card">
			<strong><?php echo esc_html( smartchat_overview_format_seconds( $stats->avg_first_response_sec ?? 0 ) ); ?></strong>
			<span><?php esc_html_e( 'Avg First Response', 'smartcode-live-chat' ); ?></span>
		</div>
	</div>

	<!-- Rating breakdown -->
	<h2><?php esc_html_e( 'Rating Breakdown', 'smartcode-live-chat' ); ?></h2>

	<?php if ( ! $smartchat_rated ) : ?>
		<p><?php esc_html_e( 'No ratings recorded in this period.', 'smartcode-live-chat' ); ?></p>
	<?php else : ?>
		<table class="widefat striped" style="max-width:420px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Rating', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Count', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Share', 'smartcode-live-chat' ); ?></th>
					<th style="width:160px;"><?php esc_html_e( 'Bar', 'smartcode-live-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php for ( $s = 5; $s >= 1; $s-- ) : ?>
					<?php
					$smartchat_key   = 'rating_' . $s;
					$smartchat_count = (int) ( $stats->$smartchat_key ?? 0 );
					$smartchat_pct   = $smartchat_rated ? round( $smartchat_count / $smartchat_rated * 100 ) : 0;
					?>
					<tr>
						<td>
							<span style="color:#f59e0b;"><?php echo esc_html( str_repeat( '★', $s ) ); ?></span>
						</td>
						<td><?php echo esc_html( $smartchat_count ); ?></td>
						<td><?php echo esc_html( $smartchat_pct ); ?>%</td>
						<td>
							<div style="background:#e5e7eb;border-radius:4px;height:14px;overflow:hidden;">
								<div style="background:#f59e0b;width:<?php echo esc_attr( $smartchat_pct ); ?>%;height:100%;border-radius:4px;"></div>
							</div>
						</td>
					</tr>
				<?php endfor; ?>
				<tr style="border-top:2px solid #e5e7eb;">
					<td><strong><?php esc_html_e( 'Total rated', 'smartcode-live-chat' ); ?></strong></td>
					<td><strong><?php echo esc_html( $smartchat_rated ); ?></strong></td>
					<td><?php echo esc_html( $smartchat_total ? round( $smartchat_rated / $smartchat_total * 100 ) : 0 ); ?>%</td>
					<td></td>
				</tr>
			</tbody>
		</table>
	<?php endif; ?>
</div>
