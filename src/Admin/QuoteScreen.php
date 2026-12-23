<?php
/**
 * Single quote admin screen.
 *
 * @package BrainlessITC\RequestAQuote
 */

namespace BrainlessITC\RequestAQuote\Admin;

use BrainlessITC\RequestAQuote\Quote\Quote;
use BrainlessITC\RequestAQuote\Quote\QuoteRepository;
use BrainlessITC\RequestAQuote\Quote\Statuses;

defined( 'ABSPATH' ) || exit;

/**
 * View a quote, change status, add notes, reply to the customer.
 */
class QuoteScreen {

	/**
	 * Repository.
	 *
	 * @var QuoteRepository
	 */
	private $quotes;

	/**
	 * Constructor.
	 *
	 * @param QuoteRepository $quotes Quotes.
	 */
	public function __construct( QuoteRepository $quotes ) {
		$this->quotes = $quotes;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'admin_post_blraq_save_quote', array( $this, 'handle_save' ) );
		add_action( 'admin_post_blraq_delete_quote', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_blraq_delete_note', array( $this, 'handle_delete_note' ) );
	}

	/**
	 * Delete URL.
	 *
	 * @param int $id Quote ID.
	 * @return string
	 */
	public static function delete_url( $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=blraq_delete_quote&quote=' . absint( $id ) ), 'blraq_delete_quote_' . absint( $id ) );
	}

	/**
	 * Status badge HTML.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_badge( $status ) {
		return sprintf(
			'<mark class="blraq-status blraq-status--%1$s blraq-color--%2$s"><span>%3$s</span></mark>',
			esc_attr( sanitize_html_class( $status ) ),
			esc_attr( Statuses::color( $status ) ),
			esc_html( Statuses::label( $status ) )
		);
	}

	/**
	 * Before output: mark new quotes as seen? We keep status explicit; just validate.
	 */
	public function load() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['quote'] ) ? absint( $_GET['quote'] ) : 0;
		if ( ! $this->quotes->find( $id ) ) {
			wp_die( esc_html__( 'This quote does not exist or has been deleted.', 'brainlessitc-request-product-quote-for-woocommerce' ), '', array( 'back_link' => true ) );
		}
	}

	/**
	 * Render.
	 *
	 * @param int $id Quote ID.
	 */
	public function render( $id ) {
		$quote = $this->quotes->find( $id );
		if ( ! $quote ) {
			return;
		}
		$notes = $this->quotes->get_notes( $quote->get_id() );
		?>
		<div class="wrap blraq-wrap blraq-quote-screen">
			<h1 class="wp-heading-inline">
				<?php
				/* translators: %s: quote number. */
				echo esc_html( sprintf( __( 'Quote #%s', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_number() ) );
				?>
			</h1>
			<?php echo wp_kses_post( self::status_badge( $quote->get_status() ) ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Admin::MENU_SLUG ) ); ?>" class="page-title-action"><?php esc_html_e( 'Back to quotes', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
			<hr class="wp-header-end" />

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="blraq-quote-form">
				<input type="hidden" name="action" value="blraq_save_quote" />
				<input type="hidden" name="quote_id" value="<?php echo esc_attr( (string) $quote->get_id() ); ?>" />
				<?php wp_nonce_field( 'blraq_save_quote_' . $quote->get_id() ); ?>

				<div id="poststuff">
					<div id="post-body" class="metabox-holder columns-2">
						<div id="post-body-content">
							<?php $this->render_main( $quote ); ?>
						</div>
						<div id="postbox-container-1" class="postbox-container">
							<?php $this->render_sidebar( $quote, $notes ); ?>
						</div>
					</div>
					<br class="clear" />
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Main column.
	 *
	 * @param Quote $quote Quote.
	 */
	private function render_main( Quote $quote ) {
		/**
		 * Whether the free items box is rendered (add-ons replace it with an editor).
		 *
		 * @param bool  $render Render.
		 * @param Quote $quote  Quote.
		 */
		if ( apply_filters( 'blraq_admin_render_items_box', true, $quote ) ) :
			?>
			<div class="postbox blraq-box">
				<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Requested products', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2></div>
				<div class="inside">
					<?php
					blraq_get_template(
						'emails/quote-items.php',
						array(
							'quote'         => $quote,
							'show_prices'   => true,
							'sent_to_admin' => true,
							'context'       => 'admin',
						)
					);
					?>
					<p class="description"><?php esc_html_e( 'Prices are the catalog prices at the time of the request.', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></p>
				</div>
			</div>
			<?php
		endif;

		/**
		 * Fires in the main column after the items box.
		 *
		 * @param Quote $quote Quote.
		 */
		do_action( 'blraq_admin_quote_main', $quote );
		?>
		<div class="postbox blraq-box">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Customer details', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2></div>
			<div class="inside">
				<table class="widefat striped blraq-details">
					<tbody>
						<?php foreach ( $quote->get_form_data() as $field ) : ?>
							<?php
							if ( ! is_array( $field ) || ! isset( $field['label'], $field['value'] ) || '' === (string) $field['value'] ) {
								continue;
							}
							?>
							<tr>
								<th scope="row"><?php echo esc_html( $field['label'] ); ?></th>
								<td>
									<?php
									$type = isset( $field['type'] ) ? $field['type'] : 'text';
									if ( 'email' === $type ) {
										echo '<a href="' . esc_url( 'mailto:' . $field['value'] ) . '">' . esc_html( $field['value'] ) . '</a>';
									} elseif ( 'tel' === $type ) {
										echo '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $field['value'] ) ) . '">' . esc_html( $field['value'] ) . '</a>';
									} elseif ( 'file' === $type && ! empty( $field['url'] ) ) {
										echo '<a href="' . esc_url( $field['url'] ) . '">' . esc_html( $field['value'] ) . '</a>';
									} else {
										echo nl2br( esc_html( (string) $field['value'] ) );
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="postbox blraq-box">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Reply to customer', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2></div>
			<div class="inside">
				<p>
					<label for="blraq_reply" class="screen-reader-text"><?php esc_html_e( 'Message', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></label>
					<textarea name="blraq_reply" id="blraq_reply" rows="6" class="large-text" placeholder="<?php esc_attr_e( 'Write your reply. It will be emailed to the customer together with the list of requested products.', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>"></textarea>
				</p>
				<p>
					<label>
						<input type="checkbox" name="blraq_reply_mark_replied" value="1" checked="checked" />
						<?php esc_html_e( 'Set status to "Replied"', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>
					</label>
				</p>
				<p>
					<button type="submit" name="blraq_send_reply" value="1" class="button button-primary" <?php disabled( ! is_email( $quote->get_customer_email() ) ); ?>><?php esc_html_e( 'Send reply', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></button>
					<?php if ( is_email( $quote->get_customer_email() ) ) : ?>
						<span class="description">
							<?php
							/* translators: %s: email address. */
							echo esc_html( sprintf( __( 'Sent to %s', 'brainlessitc-request-product-quote-for-woocommerce' ), $quote->get_customer_email() ) );
							?>
						</span>
					<?php endif; ?>
				</p>
			</div>
		</div>
		<?php
	}

	/**
	 * Sidebar.
	 *
	 * @param Quote $quote Quote.
	 * @param array $notes Notes.
	 */
	private function render_sidebar( Quote $quote, array $notes ) {
		$statuses = Statuses::labels();
		if ( ! isset( $statuses[ $quote->get_status() ] ) ) {
			$statuses[ $quote->get_status() ] = Statuses::label( $quote->get_status() );
		}
		?>
		<div class="postbox blraq-box">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Quote actions', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2></div>
			<div class="inside">
				<p>
					<label for="blraq_status"><strong><?php esc_html_e( 'Status', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></strong></label><br />
					<select name="blraq_status" id="blraq_status" class="widefat">
						<?php foreach ( $statuses as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $quote->get_status(), $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<?php
				/**
				 * Fires in the actions box (add-ons add fields like expiry date).
				 *
				 * @param Quote $quote Quote.
				 */
				do_action( 'blraq_admin_quote_actions', $quote );
				?>
				<div class="blraq-actions-footer">
					<a class="submitdelete blraq-confirm-delete" href="<?php echo esc_url( self::delete_url( $quote->get_id() ) ); ?>"><?php esc_html_e( 'Delete permanently', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
					<button type="submit" class="button button-primary" name="blraq_save" value="1"><?php esc_html_e( 'Update', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></button>
				</div>
			</div>
		</div>

		<div class="postbox blraq-box">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Quote information', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2></div>
			<div class="inside">
				<ul class="blraq-info">
					<?php if ( $quote->get_date_created() ) : ?>
						<li><strong><?php esc_html_e( 'Requested:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></strong> <?php echo esc_html( $quote->get_date_created()->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></li>
					<?php endif; ?>
					<li><strong><?php esc_html_e( 'Customer:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></strong>
						<?php
						if ( $quote->get_customer_id() && get_userdata( $quote->get_customer_id() ) ) {
							echo '<a href="' . esc_url( get_edit_user_link( $quote->get_customer_id() ) ) . '">' . esc_html( get_userdata( $quote->get_customer_id() )->display_name ) . '</a>';
						} else {
							esc_html_e( 'Guest', 'brainlessitc-request-product-quote-for-woocommerce' );
						}
						?>
					</li>
					<?php if ( $quote->get_order_id() ) : ?>
						<?php $order = wc_get_order( $quote->get_order_id() ); ?>
						<li><strong><?php esc_html_e( 'Order:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></strong>
							<?php echo $order ? '<a href="' . esc_url( $order->get_edit_order_url() ) . '">#' . esc_html( $order->get_order_number() ) . '</a>' : '#' . esc_html( (string) $quote->get_order_id() ); ?>
						</li>
					<?php endif; ?>
					<?php if ( $quote->get_customer_ip() ) : ?>
						<li><strong><?php esc_html_e( 'IP address:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></strong> <?php echo esc_html( $quote->get_customer_ip() ); ?></li>
					<?php endif; ?>
					<li><strong><?php esc_html_e( 'Source:', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></strong> <?php echo esc_html( 'admin' === $quote->get_source() ? __( 'Created by admin', 'brainlessitc-request-product-quote-for-woocommerce' ) : __( 'Storefront', 'brainlessitc-request-product-quote-for-woocommerce' ) ); ?></li>
				</ul>
				<?php
				/**
				 * Fires in the information box.
				 *
				 * @param Quote $quote Quote.
				 */
				do_action( 'blraq_admin_quote_info', $quote );
				?>
			</div>
		</div>

		<?php
		/**
		 * Fires in the sidebar before notes.
		 *
		 * @param Quote $quote Quote.
		 */
		do_action( 'blraq_admin_quote_sidebar', $quote );
		?>

		<div class="postbox blraq-box">
			<div class="postbox-header"><h2 class="hndle"><?php esc_html_e( 'Notes', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></h2></div>
			<div class="inside">
				<p>
					<label for="blraq_note" class="screen-reader-text"><?php esc_html_e( 'Add note', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></label>
					<textarea name="blraq_note" id="blraq_note" rows="3" class="widefat" placeholder="<?php esc_attr_e( 'Private note (not visible to the customer)', 'brainlessitc-request-product-quote-for-woocommerce' ); ?>"></textarea>
				</p>
				<p><button type="submit" class="button" name="blraq_add_note" value="1"><?php esc_html_e( 'Add note', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></button></p>
				<ul class="blraq-notes">
					<?php if ( empty( $notes ) ) : ?>
						<li class="blraq-note blraq-note--empty"><?php esc_html_e( 'There are no notes yet.', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></li>
					<?php endif; ?>
					<?php foreach ( $notes as $note ) : ?>
						<?php
						$date = new \WC_DateTime( $note['date_created_gmt'], new \DateTimeZone( 'UTC' ) );
						$date->setTimezone( new \DateTimeZone( wc_timezone_string() ) );
						$type_labels = array(
							'customer' => __( 'Sent to customer', 'brainlessitc-request-product-quote-for-woocommerce' ),
							'system'   => __( 'System', 'brainlessitc-request-product-quote-for-woocommerce' ),
							'private'  => __( 'Private', 'brainlessitc-request-product-quote-for-woocommerce' ),
							'incoming' => __( 'From customer', 'brainlessitc-request-product-quote-for-woocommerce' ),
						);
						?>
						<li class="blraq-note blraq-note--<?php echo esc_attr( sanitize_html_class( $note['type'] ) ); ?>">
							<div class="blraq-note__content"><?php echo wp_kses_post( wpautop( $note['content'] ) ); ?></div>
							<p class="blraq-note__meta">
								<?php echo esc_html( $date->date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?>
								<?php echo $note['author_name'] ? esc_html( ' · ' . $note['author_name'] ) : ''; ?>
								<?php echo esc_html( ' · ' . ( isset( $type_labels[ $note['type'] ] ) ? $type_labels[ $note['type'] ] : $note['type'] ) ); ?>
								<?php if ( 'system' !== $note['type'] ) : ?>
									· <a class="blraq-delete-note" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=blraq_delete_note&quote=' . $quote->get_id() . '&note=' . absint( $note['id'] ) ), 'blraq_delete_note_' . absint( $note['id'] ) ) ); ?>"><?php esc_html_e( 'Delete', 'brainlessitc-request-product-quote-for-woocommerce' ); ?></a>
								<?php endif; ?>
							</p>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>
		</div>
		<?php
	}

	/**
	 * Save: status, notes, reply.
	 */
	public function handle_save() {
		$id = isset( $_POST['quote_id'] ) ? absint( $_POST['quote_id'] ) : 0;
		check_admin_referer( 'blraq_save_quote_' . $id );
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quotes.', 'brainlessitc-request-product-quote-for-woocommerce' ), 403 );
		}
		$quote = $this->quotes->find( $id );
		if ( ! $quote ) {
			wp_die( esc_html__( 'This quote does not exist or has been deleted.', 'brainlessitc-request-product-quote-for-woocommerce' ), 404 );
		}

		$message = 'saved';

		/**
		 * Fires before the quote screen is saved, after the nonce and capability
		 * checks. Add-ons read and sanitize their own fields.
		 *
		 * @param Quote $quote Quote.
		 */
		do_action( 'blraq_admin_before_save_quote', $quote );

		$note = isset( $_POST['blraq_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['blraq_note'] ) ) : '';
		if ( '' !== trim( $note ) ) {
			$this->quotes->add_note( $quote->get_id(), $note, 'private' );
		}

		$status = isset( $_POST['blraq_status'] ) ? sanitize_key( wp_unslash( $_POST['blraq_status'] ) ) : $quote->get_status();

		$reply = isset( $_POST['blraq_reply'] ) ? wp_kses_post( wp_unslash( $_POST['blraq_reply'] ) ) : '';
		if ( isset( $_POST['blraq_send_reply'] ) && '' !== trim( wp_strip_all_tags( $reply ) ) ) {
			$sent = $this->send_reply( $quote, $reply );
			$message = $sent ? 'reply_sent' : 'reply_failed';
			if ( $sent && ! empty( $_POST['blraq_reply_mark_replied'] ) && Statuses::exists( 'replied' ) && in_array( $status, array( 'new', 'processing' ), true ) ) {
				$status = 'replied';
			}
		}

		if ( $status !== $quote->get_status() && ( Statuses::exists( $status ) ) ) {
			$this->quotes->update_status( $quote, $status );
		} else {
			$this->quotes->save( $quote );
		}

		/**
		 * Fires after the quote screen was saved (nonce and capability already verified).
		 *
		 * @param Quote $quote Quote.
		 */
		do_action( 'blraq_admin_save_quote', $quote );

		wp_safe_redirect( add_query_arg( 'blraq_msg', $message, $quote->get_admin_url() ) );
		exit;
	}

	/**
	 * Email a reply and log it as a customer note.
	 *
	 * @param Quote  $quote   Quote.
	 * @param string $message Message (HTML allowed).
	 * @return bool
	 */
	public function send_reply( Quote $quote, $message ) {
		$sent   = false;
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['BLRAQ_Customer_Quote_Reply'] ) ) {
			$cb = static function ( $result ) use ( &$sent ) {
				$sent = $result;
			};
			add_action( 'blraq_customer_reply_sent', $cb );
			$emails['BLRAQ_Customer_Quote_Reply']->trigger( $quote, $message );
			remove_action( 'blraq_customer_reply_sent', $cb );
		}

		$this->quotes->add_note( $quote->get_id(), $message, $sent ? 'customer' : 'private' );
		return (bool) $sent;
	}

	/**
	 * Delete a quote.
	 */
	public function handle_delete() {
		$id = isset( $_GET['quote'] ) ? absint( $_GET['quote'] ) : 0;
		check_admin_referer( 'blraq_delete_quote_' . $id );
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quotes.', 'brainlessitc-request-product-quote-for-woocommerce' ), 403 );
		}
		$this->quotes->delete( $id );
		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::MENU_SLUG . '&blraq_msg=deleted' ) );
		exit;
	}

	/**
	 * Delete a note.
	 */
	public function handle_delete_note() {
		$note_id  = isset( $_GET['note'] ) ? absint( $_GET['note'] ) : 0;
		$quote_id = isset( $_GET['quote'] ) ? absint( $_GET['quote'] ) : 0;
		check_admin_referer( 'blraq_delete_note_' . $note_id );
		if ( ! current_user_can( Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage quotes.', 'brainlessitc-request-product-quote-for-woocommerce' ), 403 );
		}
		$this->quotes->delete_note( $note_id, $quote_id );
		wp_safe_redirect( admin_url( 'admin.php?page=' . Admin::MENU_SLUG . '&quote=' . $quote_id . '&blraq_msg=note_deleted' ) );
		exit;
	}
}
