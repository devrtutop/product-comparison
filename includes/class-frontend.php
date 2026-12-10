<?php
defined( 'ABSPATH' ) || exit;

final class RT_Compare_Frontend {

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ], 40 );
		add_action( 'wp_footer', [ __CLASS__, 'render_bar' ], 20 );
		add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'account_menu_items' ], 21 );
		add_filter( 'woocommerce_get_endpoint_url', [ __CLASS__, 'account_endpoint_url' ], 21, 2 );
		add_action( 'template_redirect', [ __CLASS__, 'redirect_account_endpoint' ] );
		add_filter( 'body_class', [ __CLASS__, 'body_class' ] );
	}

	public static function labels(): array {
		return [
			'add'    => __( 'Compare', 'rt-compare' ),
			'remove' => __( 'Remove from compare', 'rt-compare' ),
			'saved'  => __( 'In compare', 'rt-compare' ),
			'max'    => sprintf(
				/* translators: %d: maximum number of products */
				__( 'You can compare up to %d products.', 'rt-compare' ),
				RT_Compare_Store::MAX_ITEMS
			),
		];
	}

	public static function page_url(): string {
		$page_id = self::page_id();

		if ( $page_id ) {
			$url = get_permalink( $page_id );
			if ( is_string( $url ) && $url !== '' ) {
				return $url;
			}
		}

		return home_url( '/compare/' );
	}

	public static function page_id(): int {
		static $page_id = null;

		if ( $page_id !== null ) {
			return $page_id;
		}

		$page = get_page_by_path( 'compare' );
		if ( $page instanceof WP_Post && $page->post_status === 'publish' ) {
			$page_id = (int) $page->ID;
			return $page_id;
		}

		$pages = get_pages(
			[
				'meta_key'   => '_wp_page_template',
				'meta_value' => 'page-compare.php',
				'number'     => 1,
			]
		);

		$page_id = ! empty( $pages[0] ) ? (int) $pages[0]->ID : 0;

		return $page_id;
	}

	public static function is_compare_page(): bool {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'compare' ) ) {
			return true;
		}

		return is_page( 'compare' ) || is_page_template( 'page-compare.php' );
	}

	public static function enqueue_assets(): void {
		if ( is_admin() ) {
			return;
		}

		$css = RT_COMPARE_DIR . '/assets/frontend.css';
		$js  = RT_COMPARE_DIR . '/assets/compare.js';
		$ids = RT_Compare_Store::ids();

		wp_enqueue_style(
			'rt-compare-app',
			RT_COMPARE_URL . 'assets/frontend.css',
			[ 'rt-global' ],
			file_exists( $css ) ? (string) filemtime( $css ) : RT_COMPARE_VERSION
		);

		wp_enqueue_script(
			'rt-compare-app',
			RT_COMPARE_URL . 'assets/compare.js',
			[],
			file_exists( $js ) ? (string) filemtime( $js ) : RT_COMPARE_VERSION,
			true
		);

		wp_localize_script(
			'rt-compare-app',
			'rtCompareData',
			[
				'ajaxUrl'     => RT_Compare_Ajax::url(),
				'restUrl'     => RT_Compare_Ajax::rest_url(),
				'syncUrl'     => RT_Compare_Ajax::sync_url(),
				'productsUrl' => RT_Compare_Ajax::products_url(),
				'pageUrl'     => self::page_url(),
				'action'      => RT_Compare_Ajax::ACTION,
				'nonce'       => wp_create_nonce( RT_Compare_Ajax::ACTION ),
				'restNonce'   => wp_create_nonce( 'wp_rest' ),
				'ids'         => array_values( array_map( 'intval', $ids ) ),
				'items'       => self::bar_items( $ids ),
				'max'         => RT_Compare_Store::MAX_ITEMS,
				'isPage'      => self::is_compare_page(),
				'labels'      => self::labels(),
				'countOne'    => __( '%d item', 'rt-compare' ),
				'countMany'   => __( '%d items', 'rt-compare' ),
			]
		);
	}

	/**
	 * Compact product payloads for the floating bar.
	 *
	 * @param int[] $ids Product IDs.
	 * @return array<int, array<string, mixed>>
	 */
	public static function bar_items( array $ids ): array {
		$items = [];

		foreach ( $ids as $product_id ) {
			$product_id = absint( $product_id );
			$product    = $product_id && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$image_id  = (int) $product->get_image_id();
			$image_src = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_gallery_thumbnail' ) : '';

			$items[] = [
				'id'        => $product_id,
				'title'     => $product->get_name(),
				'permalink' => get_permalink( $product_id ),
				'image'     => is_string( $image_src ) ? $image_src : '',
			];
		}

		return $items;
	}

	/**
	 * @param array $items Account menu items.
	 * @return array
	 */
	public static function account_menu_items( $items ): array {
		if ( ! is_array( $items ) ) {
			return [];
		}

		if ( isset( $items['compare'] ) ) {
			return $items;
		}

		$label = __( 'Compare', 'rt-compare' );
		$pos   = array_search( 'customer-logout', array_keys( $items ), true );

		if ( $pos === false ) {
			$items['compare'] = $label;
			return $items;
		}

		return array_slice( $items, 0, $pos, true )
			+ [ 'compare' => $label ]
			+ array_slice( $items, $pos, null, true );
	}

	/**
	 * Point the account Compare item at the themed /compare/ page.
	 *
	 * @param string $url      Endpoint URL.
	 * @param string $endpoint Endpoint slug.
	 */
	public static function account_endpoint_url( $url, $endpoint ): string {
		if ( $endpoint === 'compare' ) {
			return self::page_url();
		}

		return is_string( $url ) ? $url : '';
	}

	public static function redirect_account_endpoint(): void {
		if ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'compare' ) ) {
			return;
		}

		if ( is_page( 'compare' ) ) {
			return;
		}

		wp_safe_redirect( self::page_url() );
		exit;
	}

	/**
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ): array {
		if ( ! is_array( $classes ) ) {
			return [];
		}

		if ( self::is_compare_page() ) {
			$classes[] = 'rt-compare-page';
		}

		return $classes;
	}

	/**
	 * @param int   $product_id Product ID.
	 * @param array $args       Button args.
	 */
	public static function render_button( int $product_id, array $args = [] ): void {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return;
		}

		$args = wp_parse_args(
			$args,
			[
				'class'      => '',
				'show_label' => false,
			]
		);

		$in      = RT_Compare_Store::has( $product_id );
		$labels  = self::labels();
		$visible = $in ? $labels['saved'] : $labels['add'];
		$aria    = $in ? $labels['remove'] : $labels['add'];
		$class   = trim( (string) $args['class'] . ' rt-compare-button' . ( $in ? ' is-active' : '' ) );
		$icon    = function_exists( 'rt_icon' )
			? rt_icon( 'shuffle', [ 'echo' => false, 'class' => 'rt-icon--sm' ] )
			: '';

		printf(
			'<button type="button" class="%1$s" data-rt-compare="%2$d" aria-pressed="%3$s" aria-label="%4$s">',
			esc_attr( $class ),
			$product_id,
			$in ? 'true' : 'false',
			esc_attr( $aria )
		);

		echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme icon helper.

		if ( ! empty( $args['show_label'] ) ) {
			printf(
				'<span class="rt-compare-button__label">%s</span>',
				esc_html( $visible )
			);
		}

		echo '</button>';
	}

	public static function render_page(): void {
		$ids      = RT_Compare_Store::published_ids();
		$shop_url = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'shop' )
			: home_url( '/shop/' );

		echo '<div class="rt-compare" data-rt-compare-page>';

		if ( ! $ids ) {
			self::render_empty( $shop_url );
		} else {
			self::render_toolbar( count( $ids ) );
			self::render_table( $ids );
			self::render_empty( $shop_url, true );
		}

		echo '</div>';
	}

	public static function render_bar(): void {
		if ( is_admin() || self::is_compare_page() ) {
			return;
		}

		$ids   = RT_Compare_Store::published_ids();
		$items = self::bar_items( $ids );
		$count = count( $items );
		$label = sprintf(
			_n( '%d item', '%d items', $count, 'rt-compare' ),
			$count
		);
		$btn   = function_exists( 'rt_button_classes' )
			? rt_button_classes( 'primary', 'btn-sm rt-compare-bar__submit' )
			: 'btn btn--primary btn-sm rt-compare-bar__submit';
		?>
		<div class="rt-compare-bar" data-rt-compare-bar<?php echo $count ? '' : ' hidden'; ?>>
			<div class="container rt-compare-bar__inner">
				<p class="rt-compare-bar__count" data-rt-compare-count><?php echo esc_html( $label ); ?></p>
				<ul class="rt-compare-bar__list" data-rt-compare-bar-list>
					<?php foreach ( $items as $item ) : ?>
						<?php self::render_bar_item( $item ); ?>
					<?php endforeach; ?>
				</ul>
				<p class="rt-compare-bar__notice" data-rt-compare-notice hidden></p>
				<div class="rt-compare-bar__actions">
					<button type="button" class="rt-compare-bar__clear" data-rt-compare-clear>
						<?php esc_html_e( 'Clear', 'rt-compare' ); ?>
					</button>
					<a class="<?php echo esc_attr( $btn ); ?>" href="<?php echo esc_url( self::page_url() ); ?>">
						<?php esc_html_e( 'Compare', 'rt-compare' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $item Bar item.
	 */
	public static function render_bar_item( array $item ): void {
		$id    = isset( $item['id'] ) ? (int) $item['id'] : 0;
		$title = isset( $item['title'] ) ? (string) $item['title'] : '';
		$url   = isset( $item['permalink'] ) ? (string) $item['permalink'] : '';
		$image = isset( $item['image'] ) ? (string) $item['image'] : '';
		if ( ! $id ) {
			return;
		}
		?>
		<li class="rt-compare-bar__item" data-rt-compare-item="<?php echo esc_attr( (string) $id ); ?>">
			<a class="rt-compare-bar__thumb" href="<?php echo esc_url( $url ); ?>">
				<?php if ( $image ) : ?>
					<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $title ); ?>" width="48" height="48" />
				<?php endif; ?>
			</a>
			<button
				type="button"
				class="rt-compare-bar__remove"
				data-rt-compare-remove="<?php echo esc_attr( (string) $id ); ?>"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Remove %s from compare', 'rt-compare' ), $title ) ); ?>"
			>
				<?php
				if ( function_exists( 'rt_icon' ) ) {
					rt_icon( 'x', [ 'class' => 'rt-icon--sm' ] );
				} else {
					echo '&times;';
				}
				?>
			</button>
		</li>
		<?php
	}

	private static function render_toolbar( int $total ): void {
		$label = sprintf(
			_n( '%d item', '%d items', $total, 'rt-compare' ),
			$total
		);
		?>
		<div class="rt-compare__toolbar">
			<p class="rt-compare__count" data-rt-compare-count><?php echo esc_html( $label ); ?></p>
			<button type="button" class="rt-compare__clear" data-rt-compare-clear>
				<?php esc_html_e( 'Clear all', 'rt-compare' ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * @param int[] $ids Product IDs.
	 */
	private static function render_table( array $ids ): void {
		$products = [];

		foreach ( $ids as $product_id ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( $product instanceof WC_Product ) {
				$products[ (int) $product_id ] = $product;
			}
		}

		if ( ! $products ) {
			return;
		}

		$rows = self::table_rows( $products );

		echo '<div class="rt-compare__scroll" data-rt-compare-grid>';
		echo '<table class="rt-compare-table">';
		echo '<thead><tr>';
		echo '<th scope="col" class="rt-compare-table__label">' . esc_html__( 'Product', 'rt-compare' ) . '</th>';

		foreach ( $products as $product_id => $product ) {
			echo '<th scope="col" data-rt-compare-item="' . esc_attr( (string) $product_id ) . '">';
			self::render_product_head( $product );
			echo '</th>';
		}

		echo '</tr></thead><tbody>';

		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<th scope="row" class="rt-compare-table__label">' . esc_html( $row['label'] ) . '</th>';
			foreach ( $products as $product_id => $product ) {
				unset( $product );
				$value = isset( $row['values'][ $product_id ] ) ? $row['values'][ $product_id ] : '&mdash;';
				echo '<td data-rt-compare-item="' . esc_attr( (string) $product_id ) . '">' . $value . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built.
			}
			echo '</tr>';
		}

		echo '<tr class="rt-compare-table__actions-row">';
		echo '<th scope="row" class="rt-compare-table__label">' . esc_html__( 'Add to cart', 'rt-compare' ) . '</th>';
		foreach ( $products as $product_id => $product ) {
			echo '<td data-rt-compare-item="' . esc_attr( (string) $product_id ) . '">';
			self::render_add_to_cart( $product );
			echo '</td>';
		}
		echo '</tr>';

		echo '</tbody></table></div>';
	}

	private static function render_product_head( WC_Product $product ): void {
		$product_id = (int) $product->get_id();
		$title      = $product->get_name();
		$permalink  = get_permalink( $product_id );
		$image_id   = (int) $product->get_image_id();
		?>
		<div class="rt-compare-head">
			<button
				type="button"
				class="rt-compare-head__remove"
				data-rt-compare-remove="<?php echo esc_attr( (string) $product_id ); ?>"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Remove %s from compare', 'rt-compare' ), $title ) ); ?>"
			>
				<?php
				if ( function_exists( 'rt_icon' ) ) {
					rt_icon( 'x', [ 'class' => 'rt-icon--sm' ] );
				} else {
					echo '&times;';
				}
				?>
			</button>
			<a class="rt-compare-head__media" href="<?php echo esc_url( $permalink ); ?>">
				<?php
				if ( function_exists( 'rt_img_id' ) ) {
					rt_img_id( $image_id, 'rt-compare-head__image img-cover', $title, 'woocommerce_thumbnail' );
				} elseif ( $image_id ) {
					echo wp_get_attachment_image( $image_id, 'woocommerce_thumbnail' );
				}
				?>
			</a>
			<a class="rt-compare-head__title" href="<?php echo esc_url( $permalink ); ?>">
				<?php echo esc_html( $title ); ?>
			</a>
			<?php if ( $product->get_price_html() ) : ?>
				<div class="rt-compare-head__price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_add_to_cart( WC_Product $product ): void {
		$url   = $product->add_to_cart_url();
		$text  = $product->add_to_cart_text();
		$class = function_exists( 'rt_button_classes' )
			? rt_button_classes( 'primary', 'btn-sm rt-compare-table__cart' )
			: 'btn btn--primary btn-sm rt-compare-table__cart';

		$ajax = $product->supports( 'ajax_add_to_cart' ) && $product->is_purchasable() && $product->is_in_stock() && $product->is_type( 'simple' );
		if ( $ajax ) {
			$class .= ' ajax_add_to_cart add_to_cart_button';
		}

		printf(
			'<a class="%1$s" href="%2$s" data-product_id="%3$d" data-product-id="%3$d" data-quantity="1">%4$s</a>',
			esc_attr( $class ),
			esc_url( $url ),
			(int) $product->get_id(),
			esc_html( $text )
		);
	}

	/**
	 * @param array<int, WC_Product> $products Products keyed by ID.
	 * @return array<int, array{label: string, values: array<int, string>}>
	 */
	private static function table_rows( array $products ): array {
		$dash = '&mdash;';
		$rows = [
			[
				'label'  => __( 'Price', 'rt-compare' ),
				'values' => [],
			],
			[
				'label'  => __( 'SKU', 'rt-compare' ),
				'values' => [],
			],
			[
				'label'  => __( 'Availability', 'rt-compare' ),
				'values' => [],
			],
			[
				'label'  => __( 'Weight', 'rt-compare' ),
				'values' => [],
			],
			[
				'label'  => __( 'Dimensions', 'rt-compare' ),
				'values' => [],
			],
			[
				'label'  => __( 'Categories', 'rt-compare' ),
				'values' => [],
			],
		];

		$attr_keys = [];

		foreach ( $products as $product_id => $product ) {
			$price = $product->get_price_html();
			$sku   = $product->get_sku();
			$rows[0]['values'][ $product_id ] = $price ? wp_kses_post( $price ) : $dash;
			$rows[1]['values'][ $product_id ] = $sku !== '' ? esc_html( $sku ) : $dash;
			$rows[2]['values'][ $product_id ] = $product->is_in_stock()
				? esc_html__( 'In stock', 'rt-compare' )
				: esc_html__( 'Out of stock', 'rt-compare' );
			$rows[3]['values'][ $product_id ] = $product->has_weight()
				? esc_html( wc_format_weight( $product->get_weight() ) )
				: $dash;
			$rows[4]['values'][ $product_id ] = $product->has_dimensions()
				? esc_html( wc_format_dimensions( $product->get_dimensions( false ) ) )
				: $dash;

			$cats = wc_get_product_category_list( $product_id );
			$rows[5]['values'][ $product_id ] = $cats ? wp_kses_post( $cats ) : $dash;

			foreach ( $product->get_attributes() as $attribute ) {
				if ( ! $attribute instanceof WC_Product_Attribute || ! $attribute->get_visible() ) {
					continue;
				}
				$key = $attribute->get_name();
				$attr_keys[ $key ] = wc_attribute_label( $key );
			}
		}

		foreach ( $attr_keys as $key => $label ) {
			$values = [];
			foreach ( $products as $product_id => $product ) {
				$values[ $product_id ] = self::attribute_value( $product, $key, $dash );
			}
			$rows[] = [
				'label'  => $label,
				'values' => $values,
			];
		}

		return $rows;
	}

	private static function attribute_value( WC_Product $product, string $key, string $dash ): string {
		$attributes = $product->get_attributes();
		if ( empty( $attributes[ $key ] ) || ! $attributes[ $key ] instanceof WC_Product_Attribute ) {
			return $dash;
		}

		$attribute = $attributes[ $key ];
		if ( $attribute->is_taxonomy() ) {
			$terms = wc_get_product_terms( $product->get_id(), $key, [ 'fields' => 'names' ] );
			return $terms ? esc_html( implode( ', ', $terms ) ) : $dash;
		}

		$options = $attribute->get_options();
		if ( ! is_array( $options ) || ! $options ) {
			return $dash;
		}

		return esc_html( implode( ', ', array_map( 'strval', $options ) ) );
	}

	private static function render_empty( string $shop_url, bool $hidden = false ): void {
		$icon = function_exists( 'rt_icon' )
			? rt_icon( 'shuffle', [ 'echo' => false, 'class' => 'rt-icon--xl' ] )
			: '';
		$btn  = function_exists( 'rt_button_classes' )
			? rt_button_classes( 'secondary', 'compare-page__shop-link' )
			: 'btn btn--secondary compare-page__shop-link';

		printf(
			'<div class="rt-compare__empty compare-page__empty"%s>',
			$hidden ? ' hidden' : ''
		);

		if ( $icon ) {
			echo '<span class="compare-page__empty-icon" aria-hidden="true">' . $icon . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '<div class="compare-page__empty-copy">';
		echo '<p class="account-dashboard__empty">' . esc_html__( 'Your compare list is empty.', 'rt-compare' ) . '</p>';
		echo '</div>';
		printf(
			'<p class="compare-page__empty-actions"><a class="%1$s" href="%2$s">%3$s</a></p>',
			esc_attr( $btn ),
			esc_url( $shop_url ),
			esc_html__( 'Continue shopping', 'rt-compare' )
		);
		echo '</div>';
	}
}
