<?php
/**
 * Agent Dashboard view.
 *
 * @package SmartChat
 * @var object $status    Agent status DB row.
 * @var array  $chats     Chat rows.
 * @var string $date_from Active date-from filter.
 * @var string $date_to   Active date-to filter.
 * @var string $search    Active search term.
 * @var string $orderby   Active sort column.
 * @var string $order     Active sort direction (ASC|DESC).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$smartchat_is_online   = $status ? (int) $status->is_online : 0;
$smartchat_is_chatting = $status ? (int) $status->is_chatting : 0;

/**
 * Build a sortable column header URL, toggling direction on repeated clicks.
 *
 * @param string $col     Column key.
 * @param string $label   Column label.
 * @param string $current Current sort column.
 * @param string $order   Current sort direction.
 * @return string Sort link HTML.
 */
function smartchat_agent_sort_link( $col, $label, $current, $order ) {
	$new_order = ( $current === $col && 'ASC' === $order ) ? 'DESC' : 'ASC';
	$arrow     = '';
	if ( $current === $col ) {
		$arrow = ( 'ASC' === $order ) ? ' ▲' : ' ▼';
	}
	$url = add_query_arg(
		array(
			'orderby' => $col,
			'order'   => $new_order,
		)
	);
	$url = wp_nonce_url( $url, 'smartchat_agent_dashboard_filter' );
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . $arrow . '</a>';
}

$smartchat_base_url = admin_url( 'admin.php?page=smartchat' );
?>
<div class="wrap smartchat-wrap">
	<div class="smartchat-agent-dashboard-header">
		<div>
			<h1><?php esc_html_e( 'Smart Chat — My Dashboard', 'smartcode-live-chat' ); ?></h1>

			<!-- Agent availability controls -->
			<div class="smartchat-agent-controls">
				<button id="sc-toggle-btn" class="button <?php echo $smartchat_is_online ? 'sc-btn-online' : 'sc-btn-offline'; ?>">
					<?php echo $smartchat_is_online ? esc_html__( 'Go Offline', 'smartcode-live-chat' ) : esc_html__( 'Go Online', 'smartcode-live-chat' ); ?>
				</button>
				<button id="sc-start-btn" class="button button-primary"
					<?php echo ( ! $smartchat_is_online || $smartchat_is_chatting ) ? 'disabled' : ''; ?>>
					<?php esc_html_e( 'Accept Next Chat', 'smartcode-live-chat' ); ?>
				</button>
				<span class="sc-status-label">
					<?php if ( $smartchat_is_chatting ) : ?>
						<span class="sc-badge sc-badge-chatting"><?php esc_html_e( 'In Chat', 'smartcode-live-chat' ); ?></span>
					<?php elseif ( $smartchat_is_online ) : ?>
						<span class="sc-badge sc-badge-online"><?php esc_html_e( 'Available', 'smartcode-live-chat' ); ?></span>
					<?php else : ?>
						<span class="sc-badge sc-badge-offline"><?php esc_html_e( 'Offline', 'smartcode-live-chat' ); ?></span>
					<?php endif; ?>
				</span>
			</div>
		</div>

		<?php do_action( 'smartchat_agent_dashboard_header' ); ?>
	</div>

	<h2><?php esc_html_e( 'My Chats', 'smartcode-live-chat' ); ?></h2>

	<!-- Filters / search -->
		<form method="get" class="sc-filter-form">
			<input type="hidden" name="page"    value="smartchat">
			<input type="hidden" name="orderby" value="<?php echo esc_attr( $orderby ); ?>">
			<input type="hidden" name="order"   value="<?php echo esc_attr( $order ); ?>">
			<?php wp_nonce_field( 'smartchat_agent_dashboard_filter' ); ?>

		<label><?php esc_html_e( 'From:', 'smartcode-live-chat' ); ?>
			<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>">
		</label>

		<label><?php esc_html_e( 'To:', 'smartcode-live-chat' ); ?>
			<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>">
		</label>

		<label><?php esc_html_e( 'Search:', 'smartcode-live-chat' ); ?>
			<input type="search" name="search"
				value="<?php echo esc_attr( $search ); ?>"
				placeholder="<?php esc_attr_e( 'Name or email…', 'smartcode-live-chat' ); ?>"
				style="width:180px;">
		</label>

		<button class="button" type="submit"><?php esc_html_e( 'Filter', 'smartcode-live-chat' ); ?></button>
		<a href="<?php echo esc_url( $smartchat_base_url ); ?>" class="button"><?php esc_html_e( 'Reset', 'smartcode-live-chat' ); ?></a>
	</form>

	<?php if ( empty( $chats ) ) : ?>
		<p><?php esc_html_e( 'No chats found.', 'smartcode-live-chat' ); ?></p>
	<?php else : ?>

		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of chats */
					_n( '%d chat found.', '%d chats found.', count( $chats ), 'smartcode-live-chat' ),
					count( $chats )
				)
			);
			?>
		</p>

		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:40px;">#</th>
					<th><?php echo wp_kses_post( smartchat_agent_sort_link( 'customer_name', __( 'Customer', 'smartcode-live-chat' ), $orderby, $order ) ); ?></th>
					<th><?php echo wp_kses_post( smartchat_agent_sort_link( 'chat_started', __( 'Started', 'smartcode-live-chat' ), $orderby, $order ) ); ?></th>
					<th><?php esc_html_e( 'Duration', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Status', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Rating', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Transcript', 'smartcode-live-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $chats as $smartchat_chat ) : ?>
					<?php
					$smartchat_mins = $smartchat_chat->duration_seconds ? floor( $smartchat_chat->duration_seconds / 60 ) : 0;
					$smartchat_secs = $smartchat_chat->duration_seconds ? $smartchat_chat->duration_seconds % 60 : 0;

					$smartchat_status_badges = array(
						'active'    => array( 'sc-badge-online', __( 'Active', 'smartcode-live-chat' ) ),
						'closed'    => array( 'sc-badge-offline', __( 'Closed', 'smartcode-live-chat' ) ),
						'abandoned' => array( 'sc-badge-chatting', __( 'Abandoned', 'smartcode-live-chat' ) ),
						'cancelled' => array( 'sc-badge-offline', __( 'Cancelled', 'smartcode-live-chat' ) ),
					);
					$smartchat_badge         = $smartchat_status_badges[ $smartchat_chat->status ] ?? $smartchat_status_badges['closed'];

						$smartchat_transcript_url = add_query_arg(
							array(
								'page'      => 'smartchat',
								'view_chat' => $smartchat_chat->chat_id,
							),
							admin_url( 'admin.php' )
						);
						$smartchat_transcript_url = wp_nonce_url( $smartchat_transcript_url, 'smartchat_view_agent_chat' );
						?>
					<tr>
						<td><?php echo esc_html( $smartchat_chat->chat_id ); ?></td>
						<td>
							<?php echo esc_html( $smartchat_chat->customer_name ); ?><br>
							<small><?php echo esc_html( $smartchat_chat->customer_email ); ?></small>
						</td>
						<td><?php echo esc_html( get_date_from_gmt( $smartchat_chat->chat_started ) ); ?></td>
						<td><?php echo $smartchat_chat->duration_seconds ? esc_html( $smartchat_mins . 'm ' . $smartchat_secs . 's' ) : '&mdash;'; ?></td>
						<td>
							<span class="sc-badge <?php echo esc_attr( $smartchat_badge[0] ); ?>">
								<?php echo esc_html( $smartchat_badge[1] ); ?>
							</span>
						</td>
						<td>
							<?php if ( $smartchat_chat->rating ) : ?>
								<span title="<?php echo esc_attr( $smartchat_chat->rating . '/5' ); ?>" aria-label="<?php echo esc_attr( sprintf( '%d out of 5 stars', $smartchat_chat->rating ) ); ?>">
									<span style="color:#f59e0b;"><?php echo esc_html( str_repeat( '★', (int) $smartchat_chat->rating ) ); ?></span><span style="color:#d1d5db;"><?php echo esc_html( str_repeat( '★', 5 - (int) $smartchat_chat->rating ) ); ?></span>
								</span>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
							<?php do_action( 'smartchat_after_agent_dashboard_rating', $smartchat_chat ); ?>
						</td>
						<td>
							<a href="<?php echo esc_url( $smartchat_transcript_url ); ?>" class="button button-small">
								<?php esc_html_e( 'View', 'smartcode-live-chat' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

	<?php endif; ?>
</div>
