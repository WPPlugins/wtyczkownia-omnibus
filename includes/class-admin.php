<?php
/**
 * Admin: WooCommerce → Omnibus (products, price history of one product) and the box in the product.
 *
 * @package Wtyczkownia\Omnibus
 */

namespace Wtyczkownia\Omnibus;

defined( 'ABSPATH' ) || exit;

/**
 * Admin.
 */
class Admin {

	const PAGE     = 'wtyczkownia-omnibus';
	const PER_PAGE = 20;
	const ROWS     = 100;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 57 );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_wtyo_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_wtyo_add', array( __CLASS__, 'handle_add' ) );
		add_action( 'admin_post_wtyo_delete', array( __CLASS__, 'handle_delete' ) );
		add_action( 'add_meta_boxes_product', array( __CLASS__, 'product_box' ), 40 );
	}

	/**
	 * URL of the list or of the history of one product.
	 *
	 * @param int $product_id Product or variation (0 = list).
	 * @return string
	 */
	public static function url( $product_id = 0 ) {
		return admin_url( 'admin.php?page=' . self::PAGE . ( $product_id ? '&product=' . (int) $product_id : '' ) );
	}

	/**
	 * Menu.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Omnibus', 'wtyczkownia-omnibus' ), __( 'Omnibus', 'wtyczkownia-omnibus' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'render' ) );
	}

	/**
	 * Highlight Omnibus on our settings tab too.
	 *
	 * @param string|null $file Submenu file.
	 * @return string|null
	 */
	public static function submenu_file( $file ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['page'], $_GET['tab'] ) && 'wc-settings' === $_GET['page'] && Settings::TAB === $_GET['tab'] ) {
			return self::PAGE;
		}
		return $file;
	}

	/**
	 * CSS on our screens and in the product.
	 */
	public static function assets() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable
		$screen = get_current_screen();
		if ( self::PAGE !== $page && ! ( 'wc-settings' === $page && Settings::TAB === $tab ) && ! ( $screen && 'product' === $screen->id ) ) {
			return;
		}
		foreach ( array( 'settings' => 'assets/css/admin-settings.css', 'admin' => 'assets/css/admin.css' ) as $name => $file ) {
			wp_enqueue_style( 'wtyczkownia-omnibus-' . $name, WTYCZKOWNIA_OMNIBUS_URL . $file, array(), WTYCZKOWNIA_OMNIBUS_VERSION . '.' . filemtime( WTYCZKOWNIA_OMNIBUS_DIR . $file ) );
		}
	}

	/* ------------------------------------------------------------------ header */

	/**
	 * Header with tabs: the same markup and classes as every Wtyczkownia plugin
	 * (styles in assets/css/admin-settings.css).
	 *
	 * @param bool $wide Wider container (lists, one product).
	 */
	public static function header( $wide = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$on_settings = isset( $_GET['page'] ) && 'wc-settings' === $_GET['page'];
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$plugin = get_plugin_data( WTYCZKOWNIA_OMNIBUS_FILE, false, true );
		$is_pro = (bool) apply_filters( 'wtyczkownia_omnibus_is_pro', false );
		$tabs   = (array) apply_filters(
			'wtyczkownia_omnibus_tabs',
			array(
				self::url()     => __( 'Prices', 'wtyczkownia-omnibus' ),
				Settings::url() => __( 'Settings', 'wtyczkownia-omnibus' ),
			)
		);
		/**
		 * Version line (the PRO add-on appends its version).
		 *
		 * @param string $meta Text.
		 */
		/* translators: %s: version */
		$meta = apply_filters( 'wtyczkownia_omnibus_settings_meta', sprintf( __( 'Version %s', 'wtyczkownia-omnibus' ), WTYCZKOWNIA_OMNIBUS_VERSION ) );
		?>
		<div class="wtyczk-wrap<?php echo $wide ? ' wtyczk-wrap--wide' : ''; ?>">
		<div class="wtyczk-head">
			<img class="wtyczk-head__icon" src="<?php echo esc_url( (string) apply_filters( 'wtyczkownia_omnibus_settings_icon', WTYCZKOWNIA_OMNIBUS_URL . 'assets/img/icon.svg?ver=' . filemtime( WTYCZKOWNIA_OMNIBUS_DIR . 'assets/img/icon.svg' ) ) ); ?>" width="48" height="48" alt="">
			<div>
				<h1 class="wtyczk-head__title">
					<?php echo esc_html( $plugin['Name'] ); ?>
					<span class="wtyczk-head__badge<?php echo $is_pro ? ' wtyczk-head__badge--pro' : ''; ?>"><?php echo $is_pro ? 'PRO' : esc_html__( 'Free', 'wtyczkownia-omnibus' ); ?></span>
				</h1>
				<p class="wtyczk-head__meta"><?php echo esc_html( $meta ); ?></p>
			</div>
			<nav class="wtyczk-head__links" aria-label="<?php esc_attr_e( 'Plugin links', 'wtyczkownia-omnibus' ); ?>">
				<a href="<?php echo esc_url( Plugin::SITE_URL . 'kontakt/' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Help', 'wtyczkownia-omnibus' ); ?></a>
			</nav>
		</div>
		<nav class="wtyczk-tabs" aria-label="<?php esc_attr_e( 'Sections', 'wtyczkownia-omnibus' ); ?>">
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
			$i    = 0;
			foreach ( $tabs as $url => $label ) :
				if ( $on_settings ) {
					$active = Settings::url() === $url;
				} elseif ( '' !== $view ) {
					$active = false !== strpos( $url, 'view=' . $view );
				} else {
					$active = 0 === $i;
				}
				++$i;
				?>
				<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $active ? 'is-active' : ''; ?>" <?php echo $active ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
		if ( ! $on_settings ) {
			// WordPress moves admin notices behind this marker; without it they land inside our header.
			echo '<hr class="wp-header-end">';
		}
	}

	/**
	 * Close the header container.
	 */
	public static function footer() {
		echo '</div>';
	}

	/* ------------------------------------------------------------------ pages */

	/**
	 * WooCommerce → Omnibus.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="wrap">';
		self::header( true );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$id   = isset( $_GET['product'] ) ? absint( $_GET['product'] ) : 0;
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		// phpcs:enable
		if ( '' !== $view && has_action( 'wtyczkownia_omnibus_admin_view_' . $view ) ) {
			/**
			 * Own screens of the PRO add-on: admin.php?page=wtyczkownia-omnibus&view=...
			 */
			do_action( 'wtyczkownia_omnibus_admin_view_' . $view );
		} elseif ( $id ) {
			self::render_history( $id );
		} else {
			self::render_list();
		}
		self::footer();
		echo '</div>';
	}

	/**
	 * Date in the format of the shop.
	 *
	 * @param int  $ts   Timestamp.
	 * @param bool $time With time.
	 * @return string
	 */
	public static function date( $ts, $time = true ) {
		return wp_date( get_option( 'date_format' ) . ( $time ? ' ' . get_option( 'time_format' ) : '' ), $ts );
	}

	/**
	 * Label of a state that needs attention.
	 *
	 * @param string $state State.
	 * @return string
	 */
	protected static function state_label( $state ) {
		if ( 'none' === $state ) {
			return __( 'Earlier price not known', 'wtyczkownia-omnibus' );
		}
		return 'partial' === $state ? __( 'History is too short', 'wtyczkownia-omnibus' ) : '';
	}

	/**
	 * List of products.
	 */
	protected static function render_list() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- filters.
		$filter = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( $_GET['filter'] ) ) : '';
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$filter = in_array( $filter, array( 'sale', 'check' ), true ) ? $filter : '';
		$counts = Prices::counts();

		list( $rows, $total ) = Prices::query(
			array(
				'filter'   => $filter,
				'search'   => $search,
				'page'     => $paged,
				'per_page' => self::PER_PAGE,
			)
		);
		$pages   = (int) ceil( $total / self::PER_PAGE );
		$filters = array(
			''      => array( __( 'All', 'wtyczkownia-omnibus' ), $counts['all'] ),
			'sale'  => array( __( 'On sale', 'wtyczkownia-omnibus' ), $counts['sale'] ),
			'check' => array( __( 'Add earlier price', 'wtyczkownia-omnibus' ), $counts['check'] ),
		);
		if ( $counts['check'] ) :
			?>
			<div class="notice notice-warning inline"><p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: number of products, 2: number of days */
						_n( '%1$d reduced product has a price history shorter than %2$d days.', '%1$d reduced products have a price history shorter than %2$d days.', $counts['check'], 'wtyczkownia-omnibus' ),
						$counts['check'],
						Plugin::days()
					)
				);
				?>
				<?php esc_html_e( 'If they were cheaper before you installed the plugin, open the product and add the earlier price.', 'wtyczkownia-omnibus' ); ?>
			</p></div>
		<?php endif; ?>
		<div class="wtyo-card">
			<div class="wtyo-toolbar">
				<div class="wtyo-filters">
					<?php foreach ( $filters as $key => $item ) : ?>
						<a href="<?php echo esc_url( $key ? add_query_arg( 'filter', $key, self::url() ) : self::url() ); ?>" class="<?php echo $filter === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $item[0] ); ?> <span class="count"><?php echo esc_html( number_format_i18n( $item[1] ) ); ?></span></a>
					<?php endforeach; ?>
				</div>
				<form method="get" class="wtyo-search">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE ); ?>">
					<?php if ( '' !== $filter ) : ?>
						<input type="hidden" name="filter" value="<?php echo esc_attr( $filter ); ?>">
					<?php endif; ?>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Product name, SKU or ID', 'wtyczkownia-omnibus' ); ?>">
					<button class="button"><?php esc_html_e( 'Search', 'wtyczkownia-omnibus' ); ?></button>
				</form>
			</div>

			<?php if ( ! $rows ) : ?>
				<div class="wtyo-empty">
					<p><strong><?php esc_html_e( 'No products here.', 'wtyczkownia-omnibus' ); ?></strong></p>
					<?php if ( ! $counts['all'] ) : ?>
						<p><?php esc_html_e( 'The current prices of all products are being saved in the background. It takes a few minutes.', 'wtyczkownia-omnibus' ); ?></p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="wtyo-table-wrap"><table class="widefat striped wtyo-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Product', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Price now', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Regular price', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Lowest before the reduction', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Reduced since', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Last change', 'wtyczkownia-omnibus' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $rows as $r ) :
							$product = wc_get_product( $r['product_id'] );
							if ( ! $product ) {
								continue;
							}
							$label = $r['on_sale'] ? self::state_label( $r['state'] ) : '';
							?>
							<tr>
								<td><a class="row-title" href="<?php echo esc_url( self::url( $r['product_id'] ) ); ?>"><?php echo esc_html( $product->get_name() ); ?></a><?php echo $product->get_sku() ? '<br><span class="wtyo-muted">' . esc_html( $product->get_sku() ) . '</span>' : ''; ?></td>
								<td><span class="wtyo-price"><?php echo wp_kses_post( wc_price( $r['price'] ) ); ?></span><?php echo $r['on_sale'] ? ' <mark class="wtyo-status wtyo-status--sale">' . esc_html__( 'Sale', 'wtyczkownia-omnibus' ) . '</mark>' : ''; ?></td>
								<td><?php echo wp_kses_post( wc_price( $r['regular_price'] ) ); ?></td>
								<td>
									<?php echo null !== $r['lowest'] ? wp_kses_post( wc_price( $r['lowest'] ) ) : ( '' === $label ? '-' : '' ); ?>
									<?php if ( '' !== $label ) : ?>
										<mark class="wtyo-status wtyo-status--check"><?php echo esc_html( $label ); ?></mark>
									<?php endif; ?>
								</td>
								<td><?php echo $r['sale_from'] ? esc_html( self::date( Prices::ts( $r['sale_from'] ) ) ) : '-'; ?></td>
								<td><?php echo esc_html( self::date( $r['ts'] ) ); ?></td>
								<td><a href="<?php echo esc_url( self::url( $r['product_id'] ) ); ?>"><?php esc_html_e( 'Price history', 'wtyczkownia-omnibus' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
				<?php if ( $pages > 1 ) : ?>
					<div class="wtyo-pages">
						<?php
						echo wp_kses_post(
							(string) paginate_links(
								array(
									'base'    => add_query_arg( 'paged', '%#%' ),
									'format'  => '',
									'current' => $paged,
									'total'   => $pages,
								)
							)
						);
						?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Where a price comes from.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	public static function source_label( $row ) {
		$labels = array(
			'start'    => __( 'Price when the history started', 'wtyczkownia-omnibus' ),
			'manual'   => __( 'Added by hand', 'wtyczkownia-omnibus' ),
			'publish'  => __( 'Product published', 'wtyczkownia-omnibus' ),
			'hidden'   => __( 'Product not offered', 'wtyczkownia-omnibus' ),
			'edit'     => __( 'Changed in the shop', 'wtyczkownia-omnibus' ),
			'api'      => __( 'REST API', 'wtyczkownia-omnibus' ),
			'schedule' => __( 'Scheduled sale', 'wtyczkownia-omnibus' ),
			'scan'     => __( 'Daily check', 'wtyczkownia-omnibus' ),
		);
		$label = $labels[ $row['source'] ] ?? __( 'Another plugin or import', 'wtyczkownia-omnibus' );
		/**
		 * Filter the label of the source of a price (PRO).
		 *
		 * @param string $label Label.
		 * @param array  $row   Row.
		 */
		$label = (string) apply_filters( 'wtyczkownia_omnibus_source_label', $label, $row );
		$user  = $row['user_id'] ? get_userdata( $row['user_id'] ) : null;
		return $label . ( $user ? ' · ' . $user->display_name : '' );
	}

	/**
	 * Price history of one product or variation.
	 *
	 * @param int $id Product or variation.
	 */
	protected static function render_history( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			echo '<div class="wtyo-card"><p>' . esc_html__( 'This product does not exist any more.', 'wtyczkownia-omnibus' ) . '</p></div>';
			return;
		}
		echo '<p class="wtyo-back"><a href="' . esc_url( self::url() ) . '">&larr; ' . esc_html__( 'All products', 'wtyczkownia-omnibus' ) . '</a></p>';
		self::notices();

		if ( $product->is_type( 'variable' ) ) {
			echo '<div class="wtyo-card"><h2 class="wtyo-card__title">' . esc_html( $product->get_name() ) . '</h2><p>' . esc_html__( 'Every variation has its own price history:', 'wtyczkownia-omnibus' ) . '</p>';
			self::variation_links( $product );
			echo '</div>';
			return;
		}

		$rows    = Prices::history( $id );
		$calc    = Prices::calculate( $rows );
		$last    = $rows ? $rows[ count( $rows ) - 1 ] : null;
		$edit_id = $product->get_parent_id() ? $product->get_parent_id() : $id;
		?>
		<div class="wtyo-card">
			<h2 class="wtyo-card__title">
				<?php echo esc_html( $product->get_name() ); ?>
				<?php if ( $calc['on_sale'] ) : ?>
					<mark class="wtyo-status wtyo-status--sale"><?php esc_html_e( 'Sale', 'wtyczkownia-omnibus' ); ?></mark>
				<?php endif; ?>
				<a style="margin-left:auto;font-weight:400" href="<?php echo esc_url( (string) get_edit_post_link( $edit_id ) ); ?>"><?php esc_html_e( 'Edit product', 'wtyczkownia-omnibus' ); ?></a>
			</h2>
			<?php if ( $last && null !== $last['price'] ) : ?>
				<dl class="wtyo-result">
					<div><dt><?php esc_html_e( 'Price now', 'wtyczkownia-omnibus' ); ?></dt><dd><?php echo wp_kses_post( wc_price( $last['price'] ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Regular price', 'wtyczkownia-omnibus' ); ?></dt><dd><?php echo wp_kses_post( wc_price( $last['regular_price'] ) ); ?></dd></div>
					<?php if ( $calc['on_sale'] ) : ?>
						<div><dt><?php esc_html_e( 'Lowest before the reduction', 'wtyczkownia-omnibus' ); ?></dt><dd><?php echo null === $calc['lowest'] ? esc_html__( 'not known', 'wtyczkownia-omnibus' ) : wp_kses_post( wc_price( $calc['lowest'] ) ); ?></dd></div>
					<?php endif; ?>
				</dl>
				<?php if ( $calc['on_sale'] ) : ?>
					<p>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: date and time, 2: date, 3: date */
								__( 'This price started on %1$s. Prices from %2$s to %3$s count (orange line below). The result does not change while the sale price stays the same.', 'wtyczkownia-omnibus' ),
								self::date( $calc['start'] ),
								self::date( $calc['from'], false ),
								self::date( $calc['start'], false )
							)
						);
						?>
					</p>
					<?php if ( 'none' === $calc['state'] ) : ?>
						<div class="notice notice-warning inline"><p><?php echo 'regular' === Plugin::setting( 'no_history' ) ? esc_html__( 'No earlier price is known: the shop shows the regular price. If the product was cheaper in this time, add that price below.', 'wtyczkownia-omnibus' ) : esc_html__( 'No earlier price is known, so the shop shows nothing. Add the earlier price below.', 'wtyczkownia-omnibus' ); ?></p></div>
					<?php elseif ( 'partial' === $calc['state'] ) : ?>
						<div class="notice notice-warning inline"><p><?php esc_html_e( 'The history does not cover this whole time. If the product was cheaper then, add that price below.', 'wtyczkownia-omnibus' ); ?></p></div>
					<?php endif; ?>
				<?php else : ?>
					<p><?php esc_html_e( 'The product is not reduced, so the shop shows only its price.', 'wtyczkownia-omnibus' ); ?></p>
				<?php endif; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'The product is not offered now (not published or without a price).', 'wtyczkownia-omnibus' ); ?></p>
			<?php endif; ?>
		</div>

		<?php if ( $rows ) : ?>
		<div class="wtyo-card">
			<h2 class="wtyo-card__title"><?php esc_html_e( 'Price history', 'wtyczkownia-omnibus' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wtyo_save_' . $id ); ?>
				<input type="hidden" name="action" value="wtyo_save">
				<input type="hidden" name="product" value="<?php echo esc_attr( (string) $id ); ?>">
				<div class="wtyo-table-wrap"><table class="widefat wtyo-table wtyo-history-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'From', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'To', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Price', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Regular price', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Source', 'wtyczkownia-omnibus' ); ?></th>
							<th><?php esc_html_e( 'Do not count', 'wtyczkownia-omnibus' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$n = count( $rows );
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$stop = isset( $_GET['all'] ) ? 0 : max( 0, $n - self::ROWS );
						for ( $i = $n - 1; $i >= $stop; $i-- ) {
							self::history_row( $rows[ $i ], $rows[ $i + 1 ] ?? null, $calc );
						}
						?>
					</tbody>
				</table></div>
				<?php if ( $stop ) : ?>
					<p><a href="<?php echo esc_url( add_query_arg( 'all', 1, self::url( $id ) ) ); ?>"><?php esc_html_e( 'Show older prices', 'wtyczkownia-omnibus' ); ?></a></p>
				<?php endif; ?>
				<div class="wtyo-save">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'wtyczkownia-omnibus' ); ?></button>
					<p class="description"><?php esc_html_e( 'Tick only wrong prices, e.g. a typo corrected right away. A price customers could really buy at must count. The price stays in the history with your name and reason.', 'wtyczkownia-omnibus' ); ?></p>
				</div>
			</form>
		</div>
		<?php endif; ?>

		<div class="wtyo-card">
			<h2 class="wtyo-card__title"><?php esc_html_e( 'Add an earlier price', 'wtyczkownia-omnibus' ); ?></h2>
			<form method="post" class="wtyo-add" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'wtyo_add_' . $id ); ?>
				<input type="hidden" name="action" value="wtyo_add">
				<input type="hidden" name="product" value="<?php echo esc_attr( (string) $id ); ?>">
				<div>
					<label for="wtyo-add-date"><?php esc_html_e( 'From', 'wtyczkownia-omnibus' ); ?></label>
					<input type="datetime-local" id="wtyo-add-date" name="date" required max="<?php echo esc_attr( wp_date( 'Y-m-d\TH:i' ) ); ?>">
				</div>
				<div>
					<label for="wtyo-add-price"><?php echo esc_html( sprintf( /* translators: %s: currency symbol */ __( 'Price (%s)', 'wtyczkownia-omnibus' ), html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) ) ); ?></label>
					<input type="text" inputmode="decimal" id="wtyo-add-price" name="price" class="wc_input_price" required>
				</div>
				<button type="submit" class="button"><?php esc_html_e( 'Add price', 'wtyczkownia-omnibus' ); ?></button>
			</form>
			<p class="description"><?php esc_html_e( 'For prices from before you installed the plugin. The price applies until the next one in the history. Enter it the same way as in the product (with or without tax).', 'wtyczkownia-omnibus' ); ?></p>
		</div>
		<?php
		/**
		 * Below the price history (PRO).
		 *
		 * @param \WC_Product $product Product or variation.
		 * @param array       $rows    History.
		 * @param array       $calc    Calculation.
		 */
		do_action( 'wtyczkownia_omnibus_admin_history', $product, $rows, $calc );
	}

	/**
	 * One price.
	 *
	 * @param array      $row  Row.
	 * @param array|null $next Next row.
	 * @param array      $calc Calculation.
	 */
	protected static function history_row( $row, $next, $calc ) {
		$in_window = in_array( $row['id'], $calc['window'], true );
		$class     = ( $in_window ? 'is-window ' : '' ) . ( $row['excluded'] ? 'is-out' : '' );
		?>
		<tr class="<?php echo esc_attr( trim( $class ) ); ?>">
			<td><?php echo esc_html( self::date( $row['ts'] ) ); ?></td>
			<td><?php echo $next ? esc_html( self::date( $next['ts'] ) ) : esc_html__( 'now', 'wtyczkownia-omnibus' ); ?></td>
			<?php if ( null === $row['price'] ) : ?>
				<td colspan="2" class="wtyo-muted"><?php esc_html_e( 'not offered', 'wtyczkownia-omnibus' ); ?></td>
				<td><?php echo esc_html( self::source_label( $row ) ); ?></td>
				<td></td>
			<?php else : ?>
				<td>
					<span class="wtyo-price"><?php echo wp_kses_post( wc_price( $row['price'] ) ); ?></span>
					<?php if ( $row['on_sale'] ) : ?>
						<mark class="wtyo-status wtyo-status--sale"><?php esc_html_e( 'Sale', 'wtyczkownia-omnibus' ); ?></mark>
					<?php endif; ?>
					<?php if ( $calc['row'] === $row['id'] ) : ?>
						<mark class="wtyo-status wtyo-status--lowest"><?php esc_html_e( 'Lowest', 'wtyczkownia-omnibus' ); ?></mark>
					<?php endif; ?>
				</td>
				<td><?php echo wp_kses_post( wc_price( $row['regular_price'] ) ); ?></td>
				<td>
					<?php echo esc_html( self::source_label( $row ) ); ?>
					<?php if ( 'manual' === $row['source'] ) : ?>
						<br><a class="wtyo-muted" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wtyo_delete&product=' . $row['product_id'] . '&row=' . $row['id'] ), 'wtyo_delete_' . $row['id'] ) ); ?>"><?php esc_html_e( 'Delete', 'wtyczkownia-omnibus' ); ?></a>
					<?php endif; ?>
				</td>
				<td>
					<input type="hidden" name="rows[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>">
					<label><input type="checkbox" class="wtyo-out" name="out[]" value="<?php echo esc_attr( (string) $row['id'] ); ?>" <?php checked( $row['excluded'] ); ?>> <?php esc_html_e( 'Wrong price', 'wtyczkownia-omnibus' ); ?></label>
					<input type="text" class="wtyo-note" name="note[<?php echo esc_attr( (string) $row['id'] ); ?>]" value="<?php echo esc_attr( $row['note'] ); ?>" maxlength="200" placeholder="<?php esc_attr_e( 'Reason, e.g. typo', 'wtyczkownia-omnibus' ); ?>" aria-label="<?php esc_attr_e( 'Reason', 'wtyczkownia-omnibus' ); ?>">
					<?php
					if ( $row['excluded_at'] ) {
						$user = $row['excluded_by'] ? get_userdata( $row['excluded_by'] ) : null;
						$who  = ( $user ? $user->display_name . ', ' : '' ) . self::date( Prices::ts( $row['excluded_at'] ) );
						echo '<br><span class="wtyo-muted">';
						/* translators: %s: who and when */
						echo esc_html( sprintf( $row['excluded'] ? __( 'Left out: %s', 'wtyczkownia-omnibus' ) : __( 'Counted again: %s', 'wtyczkownia-omnibus' ), $who ) );
						echo '</span>';
					}
					?>
				</td>
			<?php endif; ?>
		</tr>
		<?php
	}

	/**
	 * Result of the last action.
	 */
	protected static function notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$done = isset( $_GET['done'] ) ? sanitize_key( wp_unslash( $_GET['done'] ) ) : '';
		if ( 'saved' === $done ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Saved. The lowest price was calculated again.', 'wtyczkownia-omnibus' ) . '</p></div>';
		} elseif ( 'error' === $done ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Enter a price above 0 and a date before the current price started.', 'wtyczkownia-omnibus' ) . '</p></div>';
		}
	}

	/* ------------------------------------------------------------------ actions */

	/**
	 * Product id of a checked request; stops when the user may not do it.
	 *
	 * @return int
	 */
	protected static function allowed_product() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the caller checks the nonce.
		$id = isset( $_REQUEST['product'] ) ? absint( $_REQUEST['product'] ) : 0;
		if ( ! current_user_can( 'manage_woocommerce' ) || ! wc_get_product( $id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wtyczkownia-omnibus' ), 403 );
		}
		return $id;
	}

	/**
	 * Back to the product.
	 *
	 * @param int    $id   Product.
	 * @param string $done Result.
	 */
	protected static function back( $id, $done = 'saved' ) {
		wp_safe_redirect( add_query_arg( 'done', $done, self::url( $id ) ) );
		exit;
	}

	/**
	 * Save the checkboxes.
	 */
	public static function handle_save() {
		$id = self::allowed_product();
		check_admin_referer( 'wtyo_save_' . $id );
		$rows  = isset( $_POST['rows'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['rows'] ) ) : array();
		$out   = isset( $_POST['out'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['out'] ) ) : array();
		$notes = array();
		foreach ( isset( $_POST['note'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['note'] ) ) : array() as $row_id => $note ) {
			$notes[ absint( $row_id ) ] = mb_substr( $note, 0, 200 );
		}
		Prices::set_excluded( $id, $rows, $out, $notes );
		self::back( $id );
	}

	/**
	 * Add an earlier price.
	 */
	public static function handle_add() {
		$id = self::allowed_product();
		check_admin_referer( 'wtyo_add_' . $id );
		$price = isset( $_POST['price'] ) ? (float) wc_format_decimal( sanitize_text_field( wp_unslash( $_POST['price'] ) ) ) : 0;
		$date  = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$date  = \DateTime::createFromFormat( 'Y-m-d\TH:i', substr( $date, 0, 16 ), wp_timezone() );
		$last  = Prices::latest( $id );
		if ( $price <= 0 || ! $date || $date->getTimestamp() >= ( $last ? max( $last['ts'], 1 ) : time() ) ) {
			self::back( $id, 'error' );
		}
		Prices::add(
			array(
				'product_id'    => $id,
				'parent_id'     => wc_get_product( $id )->get_parent_id(),
				'price'         => $price,
				'regular_price' => $price,
				'source'        => 'manual',
				'ts'            => $date->getTimestamp(),
			)
		);
		self::back( $id );
	}

	/**
	 * Delete a price added by hand.
	 */
	public static function handle_delete() {
		$id  = self::allowed_product();
		$row = isset( $_GET['row'] ) ? absint( $_GET['row'] ) : 0;
		check_admin_referer( 'wtyo_delete_' . $row );
		Prices::delete_manual( $id, $row );
		self::back( $id );
	}

	/* ------------------------------------------------------------------ product screen */

	/**
	 * Box in the product.
	 */
	public static function product_box() {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			add_meta_box( 'wtyo-product', __( 'Price history (Omnibus)', 'wtyczkownia-omnibus' ), array( __CLASS__, 'render_box' ), 'product', 'side', 'low' );
		}
	}

	/**
	 * Box content.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_box( $post ) {
		$product = wc_get_product( $post->ID );
		if ( $product && $product->is_type( 'variable' ) && $product->get_children() ) {
			self::variation_links( $product );
			return;
		}
		$last = $product ? Prices::latest( $post->ID ) : null;
		if ( ! $last ) {
			echo '<p>' . esc_html__( 'The history starts when the product is published with a price.', 'wtyczkownia-omnibus' ) . '</p>';
			return;
		}
		echo '<p>' . wp_kses_post( self::summary( $last ) ) . '</p><p><a href="' . esc_url( self::url( $post->ID ) ) . '">' . esc_html__( 'Price history', 'wtyczkownia-omnibus' ) . '</a></p>';
	}

	/**
	 * Price now and the lowest one, in one line.
	 *
	 * @param array|null $row Newest row.
	 * @return string HTML.
	 */
	protected static function summary( $row ) {
		if ( ! $row || null === $row['price'] ) {
			return esc_html__( 'not offered', 'wtyczkownia-omnibus' );
		}
		$text = wc_price( $row['price'] );
		if ( $row['on_sale'] ) {
			$text .= ' · ' . ( null === $row['lowest']
				? esc_html__( 'earlier price not known', 'wtyczkownia-omnibus' )
				/* translators: %s: price */
				: sprintf( esc_html__( 'lowest before the reduction: %s', 'wtyczkownia-omnibus' ), wc_price( $row['lowest'] ) ) );
		}
		return $text;
	}

	/**
	 * Links to the history of every variation.
	 *
	 * @param \WC_Product $product Product with variations.
	 */
	protected static function variation_links( $product ) {
		echo '<ul class="wtyo-box-list">';
		foreach ( $product->get_children() as $child_id ) {
			$child = wc_get_product( $child_id );
			if ( $child ) {
				echo '<li><a href="' . esc_url( self::url( $child_id ) ) . '">' . esc_html( wc_get_formatted_variation( $child, true, false, false ) ) . '</a><br>' . wp_kses_post( self::summary( Prices::latest( $child_id ) ) ) . '</li>';
			}
		}
		echo '</ul>';
	}
}
