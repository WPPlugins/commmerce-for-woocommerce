<?php
/**
 * The admin page: WooCommerce → Commmerce.
 *
 * Three stages, each with one thing to do:
 *
 *   1. Connect  environment checks, then WooCommerce's own approval screen
 *               (/wc-auth/v1/authorize) through the Commmerce connector.
 *   2. Link     sign in to Commmerce and choose which Commmerce account this
 *               store belongs to. Same sign-in as every Commmerce product.
 *   3. Status   what has been imported, what is syncing, and anything that
 *               needs attention; import again; disconnect.
 *
 * Status comes from the connector on each page view (Commmerce_Connector),
 * server side. Plain PHP, no iframe and no external scripts: both the
 * WordPress.org guidelines and the WooCommerce Marketplace forbid admin
 * iframes and remotely loaded assets.
 *
 * @package Commmerce_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page and its actions.
 */
class Commmerce_Admin {

	const PAGE     = COMMMERCE_WC_PAGE;
	const ACTION   = 'commmerce_' . COMMMERCE_WC_APP_KEY . '_connect';
	const LINK     = 'commmerce_' . COMMMERCE_WC_APP_KEY . '_link';
	const IMPORT   = 'commmerce_' . COMMMERCE_WC_APP_KEY . '_import';
	const STOP     = 'commmerce_' . COMMMERCE_WC_APP_KEY . '_disconnect';
	const RETURNED = 'commmerce_' . COMMMERCE_WC_APP_KEY . '_return';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_' . self::LINK, array( __CLASS__, 'handle_link' ) );
		add_action( 'admin_post_' . self::IMPORT, array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_' . self::STOP, array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COMMMERCE_WC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * WooCommerce → Commmerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			esc_html( COMMMERCE_WC_PRODUCT ),
			esc_html( COMMMERCE_WC_PRODUCT ),
			'manage_woocommerce',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::page_url() ), esc_html__( 'Settings', 'commmerce-for-woocommerce' ) )
		);
		return $links;
	}

	/**
	 * This page's URL, optionally with query arguments.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	public static function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=' . self::PAGE ) );
	}

	/**
	 * This page's URL for coming back with a result on it. The nonce travels
	 * with it, through the connector, WooCommerce's approval screen or the
	 * Commmerce sign-in, so flag() can tell a return this user started from a
	 * link someone else made.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private static function return_url( $args = array() ) {
		return self::page_url( array_merge( $args, array( '_wpnonce' => wp_create_nonce( self::RETURNED ) ) ) );
	}

	/**
	 * The connector URL the Connect button leads to.
	 *
	 * The connector signs a short-lived state naming this store and
	 * redirects to this store's /wc-auth/v1/authorize. The store URL is
	 * passed as a hint only: WooCommerce's approval screen is shown by THIS
	 * site, so the merchant always sees which store they are granting
	 * access to.
	 *
	 * @return string
	 */
	public static function connect_url() {
		$permalinks = '' !== (string) get_option( 'permalink_structure' ) ? 'pretty' : 'plain';
		return add_query_arg(
			array(
				'store_url'  => rawurlencode( home_url() ),
				'return_url' => rawurlencode( self::return_url() ),
				'permalinks' => $permalinks,
				'wc_version' => rawurlencode( defined( 'WC_VERSION' ) ? WC_VERSION : '' ),
				'plugin_ver' => rawurlencode( COMMMERCE_WC_VERSION ),
			),
			trailingslashit( COMMMERCE_CONNECTOR_URL ) . 'wc/connect/' . COMMMERCE_WC_APP_KEY
		);
	}

	/**
	 * Capability and nonce check shared by every action.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage this connection.', 'commmerce-for-woocommerce' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Back to this page with a message code, and stop.
	 *
	 * @param array $args Query arguments.
	 */
	private static function back( $args ) {
		wp_safe_redirect( self::return_url( $args ) );
		exit;
	}

	/**
	 * Connect: the merchant leaves for the connector, which sends them to
	 * WooCommerce's approval screen. This is the moment consent is given;
	 * nothing is sent anywhere before it.
	 */
	public static function handle_connect() {
		self::guard( self::ACTION );

		if ( ! Commmerce_Environment::can_connect() ) {
			self::back( array( 'commmerce_error' => 'environment' ) );
		}

		update_option( Commmerce_App::option( 'connect_started_at' ), time(), false );

		/*
		 * wp_redirect, not wp_safe_redirect: the destination is the
		 * Commmerce connector, which is off-site by design. It is built only
		 * from our constant and this site's own URLs.
		 */
		wp_redirect( self::connect_url() ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- off-site by design, see above.
		exit;
	}

	/**
	 * Link: ask the connector for a Commmerce sign-in URL, and send the
	 * merchant there. Commmerce brings them back to this page.
	 */
	public static function handle_link() {
		self::guard( self::LINK );

		$r   = Commmerce_Connector::link_start( self::return_url() );
		$url = isset( $r['data']['authorizeUrl'] ) ? (string) $r['data']['authorizeUrl'] : '';
		/*
		 * The Commmerce sign-in is always HTTPS. Plain HTTP is accepted only
		 * on a site marked as local development (WP_ENVIRONMENT_TYPE), for
		 * testing against a local stand-in.
		 */
		$secure = 0 === strpos( $url, 'https://' ) || ( 'local' === wp_get_environment_type() && 0 === strpos( $url, 'http://' ) );
		if ( $r['ok'] && $secure ) {
			/* Off-site by design: the Commmerce sign-in page, as returned by the connector. */
			wp_redirect( esc_url_raw( $url ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- off-site by design, see above.
			exit;
		}

		$code = 'link_failed';
		if ( 409 === $r['code'] && isset( $r['data']['error'] ) ) {
			$code = 'already linked' === $r['data']['error'] ? 'already_linked' : 'link_not_ready';
		}
		self::back( array( 'commmerce_error' => $code ) );
	}

	/**
	 * Import everything again.
	 */
	public static function handle_import() {
		self::guard( self::IMPORT );
		$r = Commmerce_Connector::import();
		self::back( $r['ok'] ? array( 'commmerce_notice' => 'imported' ) : array( 'commmerce_error' => 'import_failed' ) );
	}

	/**
	 * Disconnect: tell the connector to stop, then revoke this plugin's
	 * keys here, which stops it for certain even if the connector could not
	 * be reached.
	 */
	public static function handle_disconnect() {
		self::guard( self::STOP );
		Commmerce_Connector::disconnect();
		Commmerce_Keys::revoke_all();
		delete_option( Commmerce_App::option( 'connect_started_at' ) );
		self::back( array( 'commmerce_notice' => 'disconnected' ) );
	}

	/**
	 * Styles and the auto-refresh, on this page only. Local files: no CDN,
	 * no remote assets.
	 *
	 * @param string $hook The current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( self::PAGE . '-admin', plugins_url( 'assets/admin.css', COMMMERCE_WC_FILE ), array(), COMMMERCE_WC_VERSION );
		wp_enqueue_script( self::PAGE . '-admin', plugins_url( 'assets/admin.js', COMMMERCE_WC_FILE ), array(), COMMMERCE_WC_VERSION, true );
	}

	/**
	 * A result carried back on the URL, or null unless the URL also carries
	 * the nonce return_url() put there for this user.
	 *
	 * @param string $name Query argument.
	 * @return string|null
	 */
	private static function flag( $name ) {
		if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::RETURNED ) ) {
			return null;
		}
		return isset( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : null;
	}

	/**
	 * "5 minutes ago" for a connector UTC time, or null.
	 *
	 * @param string|null $utc "Y-m-d H:i:s" in UTC.
	 * @return string|null
	 */
	private static function ago( $utc ) {
		if ( empty( $utc ) ) {
			return null;
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( ! $ts ) {
			return null;
		}
		/* translators: %s: a time span, e.g. "5 mins". */
		return sprintf( __( '%s ago', 'commmerce-for-woocommerce' ), human_time_diff( $ts, time() ) );
	}

	/**
	 * A banner, as in the Shopify app.
	 *
	 * @param string $tone    success, info, warning or critical.
	 * @param string $heading Plain text.
	 * @param string $body    Plain text.
	 */
	private static function banner( $tone, $heading, $body = '' ) {
		?>
		<div class="cmc-banner cmc-banner--<?php echo esc_attr( $tone ); ?>" role="status">
			<div>
				<strong><?php echo esc_html( $heading ); ?></strong>
				<?php if ( $body ) : ?>
					<p><?php echo esc_html( $body ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * A badge.
	 *
	 * @param string $tone  success, info, attention, critical or neutral.
	 * @param string $label Plain text.
	 */
	private static function badge( $tone, $label ) {
		printf( '<span class="cmc-badge cmc-badge--%s">%s</span>', esc_attr( $tone ), esc_html( $label ) );
	}

	/**
	 * A one-button form posting to admin-post.php.
	 *
	 * @param string $action  admin-post action, also the nonce action.
	 * @param string $label   Button text.
	 * @param string $variant primary, secondary, plain or critical.
	 * @param bool   $enabled Whether the button can be pressed.
	 * @param string $confirm Optional confirmation question.
	 */
	private static function button( $action, $label, $variant = 'primary', $enabled = true, $confirm = '' ) {
		$class = 'cmc-btn' . ( 'secondary' === $variant ? '' : ' cmc-btn--' . $variant );
		if ( 'critical' === $variant ) {
			$class = 'cmc-btn cmc-btn--plain cmc-btn--critical';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
			<?php
			if ( $confirm ) {
				printf( ' onsubmit="%s"', esc_attr( 'return window.confirm(' . wp_json_encode( $confirm ) . ');' ) );
			}
			?>
			>
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<button type="submit" class="<?php echo esc_attr( $class ); ?>" <?php disabled( ! $enabled ); ?>><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Banners for what just happened, carried back on the URL.
	 *
	 * @param int $revoked_count Keys revoked on return from approval.
	 */
	private static function messages( $revoked_count ) {
		$success = self::flag( 'success' );
		$linked  = self::flag( 'commmerce_linked' );
		$reason  = self::flag( 'reason' );
		$error   = self::flag( 'commmerce_error' );
		$notice  = self::flag( 'commmerce_notice' );

		if ( '1' === $success ) {
			$body = __( 'Next, connect it to your Commmerce account below.', 'commmerce-for-woocommerce' );
			if ( $revoked_count > 0 ) {
				/* translators: %d: number of API keys revoked. */
				$body .= ' ' . sprintf( _n( 'The %d older key from a previous connection was revoked.', 'The %d older keys from previous connections were revoked.', $revoked_count, 'commmerce-for-woocommerce' ), $revoked_count );
			}
			self::banner( 'success', __( 'Store access approved', 'commmerce-for-woocommerce' ), $body );
		} elseif ( '0' === $success ) {
			self::banner( 'warning', __( 'Access not approved', 'commmerce-for-woocommerce' ), __( 'Nothing was connected. You can try again at any time.', 'commmerce-for-woocommerce' ) );
		}

		if ( '1' === $linked ) {
			self::banner( 'success', __( 'Connected to Commmerce', 'commmerce-for-woocommerce' ), __( 'This store is now syncing. Your existing data is being sent across below.', 'commmerce-for-woocommerce' ) );
		} elseif ( '0' === $linked ) {
			$why = array(
				'declined'        => __( 'You cancelled before approving. Nothing has changed.', 'commmerce-for-woocommerce' ),
				'no_code'         => __( 'Commmerce did not send back an approval. Please try again.', 'commmerce-for-woocommerce' ),
				'exchange_failed' => __( 'Commmerce could not confirm the approval. Please try again.', 'commmerce-for-woocommerce' ),
				'not_installed'   => __( 'The Commmerce connector is not installed for that Commmerce store. Install it in your Commmerce account, then connect again.', 'commmerce-for-woocommerce' ),
				'already_linked'  => __( 'This WooCommerce store is already connected to a different Commmerce store.', 'commmerce-for-woocommerce' ),
			);
			self::banner( 'warning', __( 'Not connected', 'commmerce-for-woocommerce' ), isset( $why[ $reason ] ) ? $why[ $reason ] : __( 'The connection did not complete. Please try again.', 'commmerce-for-woocommerce' ) );
		}

		$errors = array(
			'environment'    => __( 'Fix the items marked below first.', 'commmerce-for-woocommerce' ),
			'link_not_ready' => __( 'Your store\'s access check has not finished yet. Wait a moment, then try again.', 'commmerce-for-woocommerce' ),
			'already_linked' => __( 'This store is already connected to a Commmerce store.', 'commmerce-for-woocommerce' ),
			'link_failed'    => __( 'Commmerce could not be reached. Please try again in a moment.', 'commmerce-for-woocommerce' ),
			'import_failed'  => __( 'Sending could not be started. Please try again in a moment.', 'commmerce-for-woocommerce' ),
		);
		if ( $error && isset( $errors[ $error ] ) ) {
			self::banner( 'critical', __( 'Something went wrong', 'commmerce-for-woocommerce' ), $errors[ $error ] );
		}

		if ( 'imported' === $notice ) {
			self::banner( 'success', __( 'Sending everything again', 'commmerce-for-woocommerce' ), __( 'Progress is shown below. This continues if you close this page.', 'commmerce-for-woocommerce' ) );
		} elseif ( 'disconnected' === $notice ) {
			self::banner( 'success', __( 'Disconnected', 'commmerce-for-woocommerce' ), __( 'Syncing has stopped and this plugin\'s API keys were revoked. Data already in Commmerce stays there.', 'commmerce-for-woocommerce' ) );
		}
	}

	/**
	 * The connector's status, waiting a few seconds for a connection check
	 * that is still running: it finishes within seconds of approval, and
	 * landing on "checking" would be a dead end.
	 *
	 * @return array See Commmerce_Connector::request().
	 */
	private static function status() {
		$r = Commmerce_Connector::status();
		for ( $i = 0; $i < 4 && $r['ok'] && isset( $r['data']['connection']['status'] ) && 'pending' === $r['data']['connection']['status']; $i++ ) {
			sleep( 1 );
			$r = Commmerce_Connector::status();
		}
		return $r;
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		/*
		 * Back from a successful approval: the connector holds the newest
		 * key, so any older key of ours is now unused. Revoke them, so a
		 * reconnect never leaves live keys behind. Idempotent. Needs the
		 * capability checked above and the nonce flag() checks.
		 */
		$revoked = '1' === self::flag( 'success' ) ? Commmerce_Keys::revoke_stale() : 0;
		$status  = Commmerce_Connector::key() ? self::status() : null;
		$d       = $status && $status['ok'] ? $status['data'] : array();
		$cs      = isset( $d['connection']['status'] ) ? $d['connection']['status'] : null;
		$linked  = ! empty( $d['link'] );
		$adding  = ! empty( $d['link']['needsApproval'] );
		$moving  = 'pending' === $cs;
		foreach ( isset( $d['import'] ) ? $d['import'] : array() as $step ) {
			if ( in_array( $step['status'], array( 'pending', 'running' ), true ) ) {
				$moving = true;
			}
		}
		?>
		<div class="wrap cmc"<?php echo $moving ? ' data-cmc-refresh="5"' : ''; ?>>
			<div class="cmc-header">
				<h1><?php echo esc_html( COMMMERCE_WC_PRODUCT ); ?></h1>
				<?php
				if ( $linked && ! $adding ) {
					self::badge( 'success', __( 'Connected', 'commmerce-for-woocommerce' ) );
				}
				?>
			</div>
			<div class="cmc-stack">
				<?php
				self::messages( $revoked );

				if ( null === $status || ( ! $status['ok'] && 401 === $status['code'] ) ) {
					if ( null !== $status ) {
						self::banner( 'warning', __( 'Store access was removed', 'commmerce-for-woocommerce' ), __( 'Commmerce no longer recognises this store\'s API key (it may have been revoked in WooCommerce). Approve access again to resume syncing.', 'commmerce-for-woocommerce' ) );
					}
					self::render_access();
				} elseif ( ! $status['ok'] ) {
					self::banner( 'critical', __( 'Could not reach Commmerce', 'commmerce-for-woocommerce' ), __( 'Syncing continues in the background. Reload this page in a moment.', 'commmerce-for-woocommerce' ) );
				} elseif ( 'active' !== $cs && 'pending' !== $cs ) {
					self::banner( 'critical', __( 'The connection to your store is not working', 'commmerce-for-woocommerce' ), ! empty( $d['connection']['lastError'] ) ? $d['connection']['lastError'] : '' );
					self::render_access( true );
				} else {
					self::render_account( $d );
					if ( $linked ) {
						self::render_live( $d );
						self::render_import( $d );
					}
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Step 1: allow Commmerce to read this store, through WooCommerce's own
	 * approval screen. (In Shopify this happens on install.)
	 *
	 * @param bool $again Whether this is a re-approval.
	 */
	private static function render_access( $again = false ) {
		$checks = Commmerce_Environment::checks();
		?>
		<div class="cmc-card">
			<span class="cmc-step"><?php esc_html_e( 'Step 1 of 2', 'commmerce-for-woocommerce' ); ?></span>
			<h2><?php esc_html_e( 'Allow access to your store', 'commmerce-for-woocommerce' ); ?></h2>
			<p><?php echo esc_html( Commmerce_App::intro() ); ?></p>
			<ul class="cmc-checks">
				<?php foreach ( $checks as $check ) : ?>
					<li>
						<span class="dashicons <?php echo esc_attr( $check['ok'] ? 'dashicons-yes-alt' : ( $check['blocking'] ? 'dashicons-dismiss' : 'dashicons-warning' ) ); ?>"
							style="color:<?php echo esc_attr( $check['ok'] ? '#29845a' : ( $check['blocking'] ? '#c70a24' : '#b28400' ) ); ?>"></span>
						<span>
							<?php echo esc_html( $check['label'] ); ?>
							<?php if ( ! $check['ok'] ) : ?>
								<br><span class="cmc-subdued"><?php echo esc_html( $check['help'] ); ?></span>
							<?php endif; ?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="cmc-subdued"><?php echo esc_html( Commmerce_App::shared() ); ?></p>
			<div class="cmc-actions">
				<?php
				self::button(
					self::ACTION,
					$again ? __( 'Approve access again', 'commmerce-for-woocommerce' ) : __( 'Approve access in WooCommerce', 'commmerce-for-woocommerce' ),
					'primary',
					Commmerce_Environment::can_connect()
				);
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * The Commmerce account card: connect (step 2), or who we are connected to.
	 *
	 * @param array $d The connector's status response.
	 */
	private static function render_account( $d ) {
		$store = wp_parse_url( home_url(), PHP_URL_HOST );
		?>
		<div class="cmc-card">
			<?php if ( empty( $d['link'] ) ) : ?>
				<span class="cmc-step"><?php esc_html_e( 'Step 2 of 2', 'commmerce-for-woocommerce' ); ?></span>
				<h2><?php esc_html_e( 'Commmerce account', 'commmerce-for-woocommerce' ); ?></h2>
				<p><?php esc_html_e( 'Sign in to Commmerce and choose which store this WooCommerce store belongs to.', 'commmerce-for-woocommerce' ); ?></p>
				<p class="cmc-subdued">
					<?php
					/* translators: %s: this site's host name. */
					echo esc_html( sprintf( __( 'WooCommerce store: %s', 'commmerce-for-woocommerce' ), $store ) );
					?>
				</p>
				<div class="cmc-actions">
					<?php self::button( self::LINK, __( 'Connect to Commmerce', 'commmerce-for-woocommerce' ), 'primary', 'active' === $d['connection']['status'] ); ?>
				</div>
			<?php else : ?>
				<h2><?php esc_html_e( 'Commmerce account', 'commmerce-for-woocommerce' ); ?></h2>
				<p>
					<?php esc_html_e( 'Connected to Commmerce store', 'commmerce-for-woocommerce' ); ?>
					<span class="cmc-strong"><?php echo esc_html( $d['link']['storeCode'] ); ?></span>.
				</p>
				<?php if ( ! empty( $d['link']['needsApproval'] ) ) : ?>
					<p>
						<?php
						/* translators: %s: product name, such as DeliveryHub. */
						echo esc_html( sprintf( __( '%s is not connected yet. Approve it in Commmerce, for the same Commmerce store, to start using it.', 'commmerce-for-woocommerce' ), COMMMERCE_WC_PRODUCT ) );
						?>
					</p>
				<?php endif; ?>
				<p class="cmc-subdued">
					<?php
					/* translators: %s: this site's host name. */
					echo esc_html( sprintf( __( 'WooCommerce store: %s', 'commmerce-for-woocommerce' ), $store ) );
					?>
				</p>
				<div class="cmc-actions">
					<?php
					if ( ! empty( $d['link']['needsApproval'] ) ) {
						/* translators: %s: product name, such as DeliveryHub. */
						self::button( self::LINK, sprintf( __( 'Connect %s', 'commmerce-for-woocommerce' ), COMMMERCE_WC_PRODUCT ), 'primary', 'active' === $d['connection']['status'] );
					}
					?>
					<?php self::button( self::STOP, __( 'Disconnect', 'commmerce-for-woocommerce' ), 'critical', true, __( 'Disconnect this store? Syncing stops and this plugin\'s API keys are revoked. Data already in Commmerce stays there.', 'commmerce-for-woocommerce' ) ); ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * What this plugin sends, in words, for the live sync card.
	 *
	 * @param string[] $entities What the connected plugins sync.
	 * @return string
	 */
	private static function sends( $entities ) {
		$names = array(
			'category' => __( 'categories', 'commmerce-for-woocommerce' ),
			'product'  => __( 'products and stock', 'commmerce-for-woocommerce' ),
			'customer' => __( 'customers', 'commmerce-for-woocommerce' ),
			'order'    => __( 'paid orders', 'commmerce-for-woocommerce' ),
		);
		$list  = array();
		foreach ( $entities as $e ) {
			if ( isset( $names[ $e ] ) ) {
				$list[] = $names[ $e ];
			}
		}
		/* translators: %s: a list such as "products and stock, customers". */
		return ucfirst( sprintf( __( '%s are sent as they change, checked every few minutes. There is nothing to press.', 'commmerce-for-woocommerce' ), implode( ', ', $list ) ) );
	}

	/**
	 * The Live sync card.
	 *
	 * @param array $d The connector's status response.
	 */
	private static function render_live( $d ) {
		$live = isset( $d['live'] ) && is_array( $d['live'] ) ? $d['live'] : array();
		$last = self::ago( isset( $live['lastSyncedAt'] ) ? $live['lastSyncedAt'] : null );
		$bits = array();
		if ( ! empty( $live['synced'] ) ) {
			/* translators: %s: a number. */
			$bits[] = sprintf( __( '%s synced', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $live['synced'] ) );
		}
		if ( ! empty( $live['pending'] ) ) {
			/* translators: %s: a number. */
			$bits[] = sprintf( __( '%s waiting', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $live['pending'] ) );
		}
		$in       = isset( $d['received'] ) && is_array( $d['received'] ) ? $d['received'] : array();
		$received = array();
		if ( ! empty( $in['stock'] ) ) {
			/* translators: %s: a number. */
			$received[] = sprintf( _n( '%s stock change', '%s stock changes', (int) $in['stock'], 'commmerce-for-woocommerce' ), number_format_i18n( (int) $in['stock'] ) );
		}
		if ( ! empty( $in['shipments'] ) ) {
			/* translators: %s: a number. */
			$received[] = sprintf( _n( '%s shipment', '%s shipments', (int) $in['shipments'], 'commmerce-for-woocommerce' ), number_format_i18n( (int) $in['shipments'] ) );
		}
		if ( ! empty( $in['pending'] ) ) {
			/* translators: %s: a number. */
			$received[] = sprintf( __( '%s waiting', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $in['pending'] ) );
		}
		$failures = isset( $d['failures'] ) && is_array( $d['failures'] ) ? $d['failures'] : array();
		?>
		<div class="cmc-card">
			<h2><?php esc_html_e( 'Live sync', 'commmerce-for-woocommerce' ); ?></h2>
			<?php if ( $last ) : ?>
				<p>
					<?php esc_html_e( 'Last change sent to Commmerce', 'commmerce-for-woocommerce' ); ?>
					<span class="cmc-strong"><?php echo esc_html( $last ); ?></span>.
				</p>
			<?php else : ?>
				<p class="cmc-subdued"><?php esc_html_e( 'Nothing has changed in this store since you connected. Edit a product and it will appear here.', 'commmerce-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<?php if ( $bits || ! empty( $live['failed'] ) ) : ?>
				<p class="cmc-subdued">
					<?php echo esc_html( implode( ' · ', $bits ) ); ?>
					<?php if ( ! empty( $live['failed'] ) ) : ?>
						<?php echo $bits ? ' · ' : ''; ?><span class="cmc-critical">
						<?php
						/* translators: %s: a number. */
						echo esc_html( sprintf( __( '%s failed', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $live['failed'] ) ) );
						?>
						</span>
					<?php endif; ?>
				</p>
			<?php endif; ?>
			<?php if ( $received ) : ?>
				<p>
					<?php
					/* translators: %s: a list, such as "3 stock changes, 2 shipments". */
					echo esc_html( sprintf( __( 'Received from Commmerce: %s.', 'commmerce-for-woocommerce' ), implode( ', ', $received ) ) );
					?>
				</p>
			<?php endif; ?>
			<?php if ( ! empty( $live['pollError'] ) ) : ?>
				<p class="cmc-critical"><?php echo esc_html( $live['pollError'] ); ?></p>
			<?php endif; ?>
			<?php foreach ( $failures as $f ) : ?>
				<p class="cmc-critical"><?php echo esc_html( ucfirst( $f['entity'] ) . ' #' . $f['id'] . ': ' . $f['reason'] ); ?></p>
			<?php endforeach; ?>
			<p class="cmc-subdued"><?php echo esc_html( self::sends( isset( $d['syncs'] ) ? $d['syncs'] : array() ) ); ?></p>
		</div>
		<?php
	}

	/**
	 * The "Send existing data to Commmerce" card.
	 *
	 * @param array $d The connector's status response.
	 */
	private static function render_import( $d ) {
		$steps  = isset( $d['import'] ) && is_array( $d['import'] ) ? $d['import'] : array();
		$labels = array(
			'location' => __( 'Locations', 'commmerce-for-woocommerce' ),
			'category' => __( 'Categories', 'commmerce-for-woocommerce' ),
			'product'  => __( 'Products and stock', 'commmerce-for-woocommerce' ),
			'customer' => __( 'Customers', 'commmerce-for-woocommerce' ),
			'order'    => __( 'Orders', 'commmerce-for-woocommerce' ),
		);
		$states = array(
			'pending'  => array( 'neutral', __( 'Waiting', 'commmerce-for-woocommerce' ) ),
			'running'  => array( 'info', __( 'Sending…', 'commmerce-for-woocommerce' ) ),
			'complete' => array( 'success', __( 'Done', 'commmerce-for-woocommerce' ) ),
			'failed'   => array( 'critical', __( 'Failed', 'commmerce-for-woocommerce' ) ),
		);
		$total    = count( $steps );
		$finished = 0;
		$failed   = 0;
		$running  = false;
		foreach ( $steps as $s ) {
			$finished += 'complete' === $s['status'] ? 1 : 0;
			$failed   += 'failed' === $s['status'] ? 1 : 0;
			$running   = $running || in_array( $s['status'], array( 'pending', 'running' ), true );
		}
		?>
		<div class="cmc-card">
			<h2><?php esc_html_e( 'Send existing data to Commmerce', 'commmerce-for-woocommerce' ); ?></h2>
			<?php if ( $running ) : ?>
				<div class="cmc-progress"><span style="width:<?php echo esc_attr( (string) ( $total ? max( 4, round( 100 * $finished / $total ) ) : 4 ) ); ?>%"></span></div>
				<p>
					<?php
					/* translators: 1: steps done, 2: all steps. */
					echo esc_html( sprintf( __( 'Sending to Commmerce — %1$d of %2$d done. This continues if you close this page.', 'commmerce-for-woocommerce' ), $finished, $total ) );
					?>
				</p>
			<?php elseif ( $total && $failed === $total ) : ?>
				<p class="cmc-critical"><?php esc_html_e( 'Nothing was sent. Every part failed.', 'commmerce-for-woocommerce' ); ?></p>
			<?php elseif ( $failed ) : ?>
				<p class="cmc-critical">
					<?php
					/* translators: 1: failed steps, 2: all steps. */
					echo esc_html( sprintf( __( 'Sent, but %1$d of %2$d parts failed.', 'commmerce-for-woocommerce' ), $failed, $total ) );
					?>
				</p>
			<?php elseif ( $total ) : ?>
				<p><?php esc_html_e( 'Everything was sent to Commmerce.', 'commmerce-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<?php if ( $steps ) : ?>
				<div class="cmc-grid">
					<?php foreach ( $steps as $s ) : ?>
						<?php
						$state = isset( $states[ $s['status'] ] ) ? $states[ $s['status'] ] : array( 'neutral', $s['status'] );
						$count = '';
						if ( 'complete' === $s['status'] || 'running' === $s['status'] ) {
							/* translators: %s: a number. */
							$count = sprintf( __( '%s sent', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $s['delivered'] ) );
							if ( 'running' === $s['status'] && isset( $s['total'] ) && null !== $s['total'] && 'location' !== $s['entity'] ) {
								/* translators: %s: a number. */
								$count .= ' ' . sprintf( __( 'of %s', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $s['total'] ) );
							}
							if ( (int) $s['skipped'] ) {
								/* translators: %s: a number. */
								$count .= ', ' . sprintf( __( '%s skipped', 'commmerce-for-woocommerce' ), number_format_i18n( (int) $s['skipped'] ) );
							}
						}
						$when = 'complete' === $s['status'] ? self::ago( isset( $s['finishedAt'] ) ? $s['finishedAt'] : null ) : null;
						?>
						<span><?php echo esc_html( isset( $labels[ $s['entity'] ] ) ? $labels[ $s['entity'] ] : $s['entity'] ); ?></span>
						<span><?php self::badge( $state[0], $state[1] ); ?></span>
						<span class="cmc-subdued"><?php echo esc_html( $count ); ?></span>
						<span class="cmc-subdued"><?php echo esc_html( (string) $when ); ?></span>
						<?php if ( ! empty( $s['error'] ) ) : ?>
							<span class="cmc-span cmc-critical"><?php echo esc_html( $s['error'] ); ?></span>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
				<p class="cmc-subdued"><?php esc_html_e( 'Reads from WooCommerce, writes to Commmerce. Nothing in this store is changed. Orders waiting for payment, and grouped or external products, are skipped.', 'commmerce-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<div class="cmc-actions">
				<?php self::button( self::IMPORT, $running ? __( 'Sending…', 'commmerce-for-woocommerce' ) : __( 'Send everything again', 'commmerce-for-woocommerce' ), 'secondary', ! $running ); ?>
			</div>
		</div>
		<?php
	}
}
