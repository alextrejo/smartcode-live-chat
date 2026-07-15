<?php
/**
 * Chat History view.
 *
 * @package SmartChat
 * @var array     $result   { items, total, pages }.
 * @var array     $filters  Active filters (includes orderby, order).
 * @var WP_User[] $agents   All agents.
 * @var int       $page     Current page number.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Single transcript sub-view.
if ( isset( $_GET['view_chat'] ) ) {
	check_admin_referer( 'smartchat_view_chat' );

	$smartchat_chat_id           = absint( wp_unslash( $_GET['view_chat'] ) );
	$smartchat_chat              = SmartChat_DB::get_chat( $smartchat_chat_id );
	$smartchat_transcript        = SmartChat_DB::get_transcript( $smartchat_chat_id );
	$smartchat_render_transcript = static function () use ( $smartchat_chat, $smartchat_transcript ): void {
		$chat       = $smartchat_chat;
		$transcript = $smartchat_transcript;

		include __DIR__ . '/partial-transcript.php';
	};
	$smartchat_render_transcript();
	return;
}

/**
 * Render a sortable column header link.
 *
 * @param string $col     Column key passed to orderby.
 * @param string $label   Display text.
 * @param array  $filters Current filters array (provides orderby/order).
 * @return string HTML.
 */
function smartchat_history_sort_link( string $col, string $label, array $filters ): string {
	$current   = $filters['orderby'] ?? 'chat_started';
	$current_d = $filters['order'] ?? 'DESC';
	$new_order = ( $current === $col && 'ASC' === $current_d ) ? 'DESC' : 'ASC';
	$arrow     = '';
	if ( $current === $col ) {
		$arrow = ( 'ASC' === $current_d ) ? ' ▲' : ' ▼';
	}
	$params = array_merge(
		array_filter(
			array(
				'page'      => 'smartchat-history',
				'agent_id'  => ! empty( $filters['agent_id'] ) ? $filters['agent_id'] : '',
				'date_from' => ! empty( $filters['date_from'] ) ? $filters['date_from'] : '',
				'date_to'   => ! empty( $filters['date_to'] ) ? $filters['date_to'] : '',
				'rating'    => ! empty( $filters['rating'] ) ? $filters['rating'] : '',
			)
		),
		array(
			'orderby' => $col,
			'order'   => $new_order,
		)
	);
	$url    = wp_nonce_url( add_query_arg( $params, admin_url( 'admin.php' ) ), 'smartchat_history_filter' );
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . $arrow . '</a>';
}
?>
<div class="wrap smartchat-wrap">
	<h1><?php esc_html_e( 'Chat History', 'smartcode-live-chat' ); ?></h1>

	<!-- Filters -->
		<form method="get" class="sc-filter-form">
			<input type="hidden" name="page"    value="smartchat-history">
			<input type="hidden" name="orderby" value="<?php echo esc_attr( $filters['orderby'] ); ?>">
			<input type="hidden" name="order"   value="<?php echo esc_attr( $filters['order'] ); ?>">
			<?php wp_nonce_field( 'smartchat_history_filter' ); ?>

		<label><?php esc_html_e( 'Agent:', 'smartcode-live-chat' ); ?>
			<select name="agent_id">
				<option value=""><?php esc_html_e( 'All Agents', 'smartcode-live-chat' ); ?></option>
				<?php foreach ( $agents as $smartchat_agent ) : ?>
					<option value="<?php echo esc_attr( $smartchat_agent->ID ); ?>" <?php selected( $filters['agent_id'], $smartchat_agent->ID ); ?>>
						<?php echo esc_html( $smartchat_agent->display_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</label>

		<label><?php esc_html_e( 'From:', 'smartcode-live-chat' ); ?>
			<input type="date" name="date_from" value="<?php echo esc_attr( $filters['date_from'] ); ?>">
		</label>

		<label><?php esc_html_e( 'To:', 'smartcode-live-chat' ); ?>
			<input type="date" name="date_to" value="<?php echo esc_attr( $filters['date_to'] ); ?>">
		</label>

		<label><?php esc_html_e( 'Rating:', 'smartcode-live-chat' ); ?>
			<select name="rating">
				<option value=""><?php esc_html_e( 'All', 'smartcode-live-chat' ); ?></option>
				<?php for ( $smartchat_rating = 1; $smartchat_rating <= 5; $smartchat_rating++ ) : ?>
					<option value="<?php echo esc_attr( $smartchat_rating ); ?>" <?php selected( $filters['rating'], $smartchat_rating ); ?>>
						<?php echo esc_html( $smartchat_rating ); ?> ★
					</option>
				<?php endfor; ?>
			</select>
		</label>

		<button class="button" type="submit"><?php esc_html_e( 'Filter', 'smartcode-live-chat' ); ?></button>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=smartchat-history' ) ); ?>" class="button">
			<?php esc_html_e( 'Reset', 'smartcode-live-chat' ); ?>
		</a>
	</form>

	<p>
	<?php
	/* translators: %d = number of chats. */
	echo esc_html( sprintf( __( '%d chats found.', 'smartcode-live-chat' ), $result['total'] ) );
	?>
	</p>

	<?php if ( empty( $result['items'] ) ) : ?>
		<p><?php esc_html_e( 'No chats found.', 'smartcode-live-chat' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:40px;">#</th>
					<th><?php echo wp_kses_post( smartchat_history_sort_link( 'customer_name', __( 'Customer', 'smartcode-live-chat' ), $filters ) ); ?></th>
					<th><?php echo wp_kses_post( smartchat_history_sort_link( 'agent_name', __( 'Agent', 'smartcode-live-chat' ), $filters ) ); ?></th>
					<th><?php echo wp_kses_post( smartchat_history_sort_link( 'chat_started', __( 'Started', 'smartcode-live-chat' ), $filters ) ); ?></th>
					<th><?php esc_html_e( 'Duration', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Status', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Rating', 'smartcode-live-chat' ); ?></th>
					<th><?php esc_html_e( 'Transcript', 'smartcode-live-chat' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $result['items'] as $smartchat_history_chat ) : ?>
					<?php
					$smartchat_agent_user = get_user_by( 'id', $smartchat_history_chat->agent_id );
					$smartchat_agent_name = $smartchat_agent_user ? $smartchat_agent_user->display_name : '—';
					$smartchat_mins       = $smartchat_history_chat->duration_seconds ? floor( $smartchat_history_chat->duration_seconds / 60 ) : 0;
					$smartchat_secs       = $smartchat_history_chat->duration_seconds ? $smartchat_history_chat->duration_seconds % 60 : 0;
					?>
					<tr>
						<td><?php echo esc_html( $smartchat_history_chat->chat_id ); ?></td>
						<td>
							<?php echo esc_html( $smartchat_history_chat->customer_name ); ?>
							<br><small><?php echo esc_html( $smartchat_history_chat->customer_email ); ?></small>
						</td>
						<td><?php echo esc_html( $smartchat_agent_name ); ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $smartchat_history_chat->chat_started ) ); ?></td>
						<td><?php echo $smartchat_history_chat->duration_seconds ? esc_html( $smartchat_mins . 'm ' . $smartchat_secs . 's' ) : '&mdash;'; ?></td>
						<td><?php echo esc_html( $smartchat_history_chat->status ); ?></td>
						<td>
							<?php if ( $smartchat_history_chat->rating ) : ?>
								<span style="color:#f59e0b;"><?php echo esc_html( str_repeat( '★', (int) $smartchat_history_chat->rating ) ); ?></span><span style="color:#d1d5db;"><?php echo esc_html( str_repeat( '★', 5 - (int) $smartchat_history_chat->rating ) ); ?></span>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
							<?php do_action( 'smartchat_after_chat_history_rating', $smartchat_history_chat ); ?>
						</td>
						<td>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=smartchat-history&view_chat=' . $smartchat_history_chat->chat_id ), 'smartchat_view_chat' ) ); ?>" class="button button-small">
								<?php esc_html_e( 'View', 'smartcode-live-chat' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $result['pages'] > 1 ) : ?>
			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<?php
					$smartchat_base_url = add_query_arg(
						array_merge(
							array_filter(
								array(
									'agent_id'  => ! empty( $filters['agent_id'] ) ? $filters['agent_id'] : '',
									'date_from' => ! empty( $filters['date_from'] ) ? $filters['date_from'] : '',
									'date_to'   => ! empty( $filters['date_to'] ) ? $filters['date_to'] : '',
									'rating'    => ! empty( $filters['rating'] ) ? $filters['rating'] : '',
									'orderby'   => $filters['orderby'],
									'order'     => $filters['order'],
								)
							),
							array( 'page' => 'smartchat-history' )
						),
						admin_url( 'admin.php' )
						);
						$smartchat_base_url = wp_nonce_url( $smartchat_base_url, 'smartchat_history_filter' );
						for ( $smartchat_page_number = 1; $smartchat_page_number <= $result['pages']; $smartchat_page_number++ ) :
						$smartchat_page_url = add_query_arg( 'paged', $smartchat_page_number, $smartchat_base_url );
						?>
						<a href="<?php echo esc_url( $smartchat_page_url ); ?>"
							class="button <?php echo $smartchat_page_number === $page ? 'button-primary' : ''; ?>">
							<?php echo esc_html( $smartchat_page_number ); ?>
						</a>
					<?php endfor; ?>
				</div>
			</div>
		<?php endif; ?>
	<?php endif; ?>
</div>
