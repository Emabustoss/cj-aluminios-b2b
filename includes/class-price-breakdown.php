<?php
/**
 * Desglose transparente de precios: bloque técnico en la ficha de producto
 * y datos por línea en el carrito (código, pesos, lista/rol aplicado).
 *
 * Solo muestra información; el cálculo sigue siendo el de CJB2B_Pricing_Engine.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CJB2B_Price_Breakdown {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_ficha' ), 25 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'datos_item_carrito' ), 10, 2 );
	}

	/** "Código de matriz / SKU" en una sola línea, omitiendo lo que falte. */
	public static function codigo_y_sku( WC_Product $producto ): string {
		$id_padre = $producto->is_type( 'variation' ) ? $producto->get_parent_id() : $producto->get_id();
		$partes   = array_filter(
			array(
				CJB2B_Product_Fields::codigo_matriz( $id_padre ),
				(string) $producto->get_sku(),
			),
			'strlen'
		);

		return implode( ' / ', array_unique( $partes ) );
	}

	/* -------------------------------------------------------------- Ficha */

	public function render_ficha(): void {
		global $product;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		$id        = $product->get_id();
		$es_perfil = CJB2B_Product_Fields::es_perfil( $id ) && $product->is_type( 'variable' );
		$codigo    = self::codigo_y_sku( $product );
		$linea     = self::linea_de( $id );
		$filas     = array();

		if ( '' !== $codigo ) {
			$filas[ __( 'Código de matriz / SKU', 'cj-aluminios-b2b' ) ] = '<span class="cj-code">' . esc_html( $codigo ) . '</span>';
		}

		if ( '' !== $linea ) {
			$filas[ __( 'Línea', 'cj-aluminios-b2b' ) ] = esc_html( $linea );
		}

		if ( $es_perfil ) {
			$peso = CJB2B_Product_Fields::peso_metro( $id );

			$filas[ __( 'Largo de barra', 'cj-aluminios-b2b' ) ] = '<span class="cj-mono">6.00 m</span>';

			if ( $peso > 0 ) {
				$filas[ __( 'Peso métrico', 'cj-aluminios-b2b' ) ]   = '<span class="cj-mono">' . esc_html( number_format( $peso, 3, '.', '' ) ) . ' kg/m</span>';
				$filas[ __( 'Peso barra 6 m', 'cj-aluminios-b2b' ) ] = '<span class="cj-mono">' . esc_html( number_format( $peso * 6, 3, '.', '' ) ) . ' kg</span>';
			}

			$filas[ __( 'Acabados', 'cj-aluminios-b2b' ) ] = esc_html( self::acabados_disponibles( $product ) );
		} else {
			$filas[ __( 'Presentación', 'cj-aluminios-b2b' ) ] = esc_html( CJB2B_Frontend::presentacion( $id ) );
		}

		echo '<div class="cj-b2b cj-desglose">';
		echo '<p class="cj-desglose__titulo">' . esc_html__( 'Datos técnicos', 'cj-aluminios-b2b' ) . '</p>';
		echo '<table><tbody>';

		foreach ( $filas as $etiqueta => $valor ) {
			echo '<tr><th scope="row">' . esc_html( $etiqueta ) . '</th><td>' . wp_kses_post( $valor ) . '</td></tr>';
		}

		echo '</tbody></table>';
		echo '<p class="cj-desglose__nota">' . esc_html__( 'Precios por barra, descuento de tu lista y total estimado se calculan en el presupuesto, al agregar el producto.', 'cj-aluminios-b2b' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Los accesorios usan el precio fijo de WooCommerce: el motor de la
	 * Fase 1 no les aplica descuento por rol (se informa en el carrito).
	 */
	private static function texto_rol_accesorio(): string {
		$rol = CJB2B_Frontend::rol_actual();

		return sprintf(
			/* translators: %s: nombre de la lista */
			__( '%s — precio fijo de lista (sin descuento por rol)', 'cj-aluminios-b2b' ),
			$rol['nombre']
		);
	}

	/** Nombre de la línea técnica (Herrero, Módena, A30…) según la categoría. */
	public static function linea_de( int $product_id ): string {
		$lineas     = CJB2B_Catalog_UI::lineas();
		$categorias = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'slugs' ) );

		if ( is_wp_error( $categorias ) ) {
			return '';
		}

		foreach ( $categorias as $slug ) {
			if ( isset( $lineas[ $slug ] ) ) {
				return $lineas[ $slug ];
			}
		}

		return '';
	}

	/** "Blanco, Negro, Natural…": acabados que ya se pueden pedir (con precio cargado). */
	private static function acabados_disponibles( WC_Product $producto ): string {
		$con_precio = array();

		foreach ( $producto->get_children() as $variacion_id ) {
			$variacion = wc_get_product( $variacion_id );

			if ( ! $variacion instanceof WC_Product_Variation || 'publish' !== $variacion->get_status() || (float) $variacion->get_regular_price() <= 0 ) {
				continue;
			}

			$con_precio[ (string) ( $variacion->get_variation_attributes()['attribute_pa_acabado'] ?? '' ) ] = true;
		}

		$nombres = array();

		foreach ( array_keys( CJB2B_Admin_Settings::acabados() ) as $slug ) {
			if ( isset( $con_precio[ $slug ] ) ) {
				$nombres[] = CJB2B_Frontend::nombre_acabado( $slug );
			}
		}

		return empty( $nombres ) ? __( 'A consultar', 'cj-aluminios-b2b' ) : implode( ', ', $nombres );
	}

	/* ------------------------------------------------------------ Carrito */

	public function datos_item_carrito( $datos, $item ) {
		$producto = $item['data'] ?? null;

		if ( ! is_array( $datos ) || ! $producto instanceof WC_Product ) {
			return $datos;
		}

		$id_padre = (int) ( $item['product_id'] ?? 0 );
		$codigo   = self::codigo_y_sku( $producto );

		if ( '' !== $codigo ) {
			$datos[] = array(
				'key'   => __( 'Código de matriz / SKU', 'cj-aluminios-b2b' ),
				'value' => $codigo,
			);
		}

		if ( CJB2B_Product_Fields::es_perfil( $id_padre ) && $producto->is_type( 'variation' ) ) {
			$peso = CJB2B_Product_Fields::peso_metro( $id_padre );

			if ( $peso > 0 ) {
				$datos[] = array(
					'key'   => __( 'Peso', 'cj-aluminios-b2b' ),
					'value' => sprintf(
						/* translators: 1: kg por metro, 2: kg por barra */
						__( '%1$s kg/m | barra 6 m: %2$s kg', 'cj-aluminios-b2b' ),
						CJB2B_Frontend::numero( $peso ),
						CJB2B_Frontend::numero( $peso * 6 )
					),
				);
			}

			$datos[] = array(
				'key'   => __( 'Lista', 'cj-aluminios-b2b' ),
				'value' => CJB2B_Frontend::rol_texto(),
			);
		} else {
			$datos[] = array(
				'key'   => __( 'Presentación', 'cj-aluminios-b2b' ),
				'value' => CJB2B_Frontend::presentacion( $id_padre ),
			);

			if ( CJB2B_Frontend::precios_visibles() ) {
				$datos[] = array(
					'key'   => __( 'Precio unitario', 'cj-aluminios-b2b' ),
					'value' => CJB2B_Frontend::precio_texto( (float) $producto->get_price() ),
				);
			}

			$datos[] = array(
				'key'   => __( 'Lista', 'cj-aluminios-b2b' ),
				'value' => self::texto_rol_accesorio(),
			);
		}

		return $datos;
	}
}
