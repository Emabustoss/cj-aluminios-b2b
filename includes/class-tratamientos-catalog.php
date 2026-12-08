<?php
/**
 * Fase 3: catálogo centralizado de tratamientos (paleta comercial completa)
 * y shortcode [cj_muestrario_acabados].
 *
 * Es la única fuente de la paleta: la usan el muestrario, el simulador 2D
 * (class-simulador-2d.php) y la portada. Es una paleta VISUAL/comercial: los
 * precios siguen saliendo de los 9 acabados de CJB2B_Admin_Settings::acabados()
 * (atributo pa_acabado). La clave 'acabado' de cada tratamiento indica con
 * cuál de esos 9 se cotiza, cuando hay una equivalencia directa.
 *
 * Los HEX son solo para DIBUJAR la muestra y el simulador: no se muestran al
 * cliente (el proveedor de pintura puede cambiar y el tono no ser idéntico).
 * Son aproximaciones de pantalla (referencia RAL / muestras del
 * fabricante), no una carta de color certificada.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CJB2B_Tratamientos_Catalog {

	private static ?self $instance = null;

	const SHORTCODE     = 'cj_muestrario_acabados';
	const SCRIPT_HANDLE = 'cj-b2b-muestrario';
	const OPCION_DISP   = 'cjb2b_disponibilidad';
	const NONCE_DISP    = 'cjb2b_disponibilidad';
	const SLUG_ADMIN    = 'cjb2b-disponibilidad';

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
		add_action( 'init', array( $this, 'registrar_script' ) );
		add_action( 'admin_menu', array( $this, 'registrar_submenu' ), 25 );
		add_action( 'admin_post_cjb2b_disponibilidad', array( $this, 'guardar_disponibilidad' ) );
	}

	/* ------------------------------------------------------ Disponibilidad */

	/**
	 * Estados de disponibilidad. Son informativos: nunca bloquean un pedido
	 * (la confirmación de stock se hace por WhatsApp).
	 */
	public static function disponibilidades(): array {
		return array(
			'stock'    => __( 'En stock', 'cj-aluminios-b2b' ),
			'variable' => __( 'Consultar stock', 'cj-aluminios-b2b' ),
			'pedido'   => __( 'A pedido', 'cj-aluminios-b2b' ),
		);
	}

	/**
	 * Valores iniciales (lo que informó CJ el 08/12/2026): en stock Natural,
	 * Blanco, Negro y Anodizado; símil madera "de vez en cuando"; el resto a
	 * pedido. Se editan en CJ Aluminios B2B → Disponibilidad de colores.
	 */
	private static function disponibilidad_default(): array {
		$tratamientos = array();

		foreach ( self::tratamientos_base() as $slug => $datos ) {
			$tratamientos[ $slug ] = 'madera' === $datos['familia'] ? 'variable' : 'pedido';
		}

		$tratamientos['blanco']            = 'stock';
		$tratamientos['negro']             = 'stock';
		$tratamientos['anodizado-natural'] = 'stock';

		$acabados = array_fill_keys( array_keys( CJB2B_Admin_Settings::acabados() ), 'pedido' );

		$acabados['natural']      = 'stock';
		$acabados['blanco']       = 'stock';
		$acabados['negro']        = 'stock';
		$acabados['simil-madera'] = 'variable';

		return array(
			'tratamientos' => $tratamientos,
			'acabados'     => $acabados,
		);
	}

	private static function disponibilidad_guardada(): array {
		$defecto  = self::disponibilidad_default();
		$guardado = get_option( self::OPCION_DISP, array() );
		$guardado = is_array( $guardado ) ? $guardado : array();

		foreach ( array( 'tratamientos', 'acabados' ) as $grupo ) {
			if ( isset( $guardado[ $grupo ] ) && is_array( $guardado[ $grupo ] ) ) {
				$defecto[ $grupo ] = array_merge( $defecto[ $grupo ], array_intersect_key( $guardado[ $grupo ], $defecto[ $grupo ] ) );
			}
		}

		return $defecto;
	}

	/** Disponibilidad de un tratamiento de la paleta (muestrario y simulador). */
	public static function disponibilidad_tratamiento( string $slug ): string {
		return self::disponibilidad_guardada()['tratamientos'][ $slug ] ?? 'pedido';
	}

	/** Disponibilidad de uno de los 9 acabados que se cotizan (catálogo y carrito). */
	public static function disponibilidad_acabado( string $slug ): string {
		$clave = CJB2B_Admin_Settings::normalizar_clave_acabado( $slug );
		return self::disponibilidad_guardada()['acabados'][ $clave ] ?? 'pedido';
	}

	/** Sufijo para un <option>: '' si está en stock, " · a pedido" / " · consultar stock" si no. */
	public static function sufijo_acabado( string $slug ): string {
		$estado = self::disponibilidad_acabado( $slug );
		return 'stock' === $estado ? '' : ' · ' . mb_strtolower( self::disponibilidades()[ $estado ] );
	}

	/** Sello "En stock / A pedido" para HTML. */
	public static function sello_html( string $estado ): string {
		$etiquetas = self::disponibilidades();
		$estado    = isset( $etiquetas[ $estado ] ) ? $estado : 'pedido';

		return '<span class="cj-disp cj-disp--' . esc_attr( $estado ) . '">' . esc_html( $etiquetas[ $estado ] ) . '</span>';
	}

	public function registrar_submenu(): void {
		add_submenu_page(
			CJB2B_Admin_Settings::MENU_SLUG,
			__( 'Disponibilidad de colores', 'cj-aluminios-b2b' ),
			__( 'Disponibilidad de colores', 'cj-aluminios-b2b' ),
			'manage_options',
			self::SLUG_ADMIN,
			array( $this, 'render_admin' )
		);
	}

	public function guardar_disponibilidad(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tenés permisos suficientes.', 'cj-aluminios-b2b' ) );
		}

		check_admin_referer( self::NONCE_DISP );

		$validos = array_keys( self::disponibilidades() );
		$actual  = self::disponibilidad_guardada();
		$nuevo   = array();

		foreach ( array( 'tratamientos', 'acabados' ) as $grupo ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se sanea valor por valor abajo.
			$enviado = isset( $_POST[ $grupo ] ) && is_array( $_POST[ $grupo ] ) ? wp_unslash( $_POST[ $grupo ] ) : array();

			foreach ( $actual[ $grupo ] as $slug => $valor ) {
				$candidato                = isset( $enviado[ $slug ] ) ? sanitize_key( $enviado[ $slug ] ) : $valor;
				$nuevo[ $grupo ][ $slug ] = in_array( $candidato, $validos, true ) ? $candidato : $valor;
			}
		}

		update_option( self::OPCION_DISP, $nuevo, false );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG_ADMIN, 'guardado' => 1 ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public function render_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$disp     = self::disponibilidad_guardada();
		$estados  = self::disponibilidades();
		$familias = self::familias();
		$select   = static function ( string $nombre, string $valor ) use ( $estados ): string {
			$html = '<select name="' . esc_attr( $nombre ) . '">';
			foreach ( $estados as $clave => $etiqueta ) {
				$html .= '<option value="' . esc_attr( $clave ) . '"' . selected( $valor, $clave, false ) . '>' . esc_html( $etiqueta ) . '</option>';
			}
			return $html . '</select>';
		};
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Disponibilidad de colores', 'cj-aluminios-b2b' ); ?></h1>
			<p><?php esc_html_e( 'Es solo informativa: nunca bloquea un pedido. "A pedido" y "Consultar stock" se muestran al cliente junto al color; "En stock" se muestra solo en el muestrario.', 'cj-aluminios-b2b' ); ?></p>
			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo muestra un aviso. ?>
			<?php if ( isset( $_GET['guardado'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Disponibilidad guardada.', 'cj-aluminios-b2b' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( self::NONCE_DISP ); ?>
				<input type="hidden" name="action" value="cjb2b_disponibilidad" />

				<h2><?php esc_html_e( 'Acabados que se cotizan (catálogo y carrito)', 'cj-aluminios-b2b' ); ?></h2>
				<table class="widefat striped" style="max-width:640px">
					<tbody>
					<?php foreach ( CJB2B_Admin_Settings::acabados() as $slug => $nombre ) : ?>
						<tr><td><?php echo esc_html( $nombre ); ?></td><td><?php echo $select( 'acabados[' . $slug . ']', $disp['acabados'][ $slug ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en $select. ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Colores del muestrario y del simulador', 'cj-aluminios-b2b' ); ?></h2>
				<table class="widefat striped" style="max-width:640px">
					<tbody>
					<?php foreach ( self::tratamientos_base() as $slug => $datos ) : ?>
						<tr>
							<td><?php echo esc_html( $familias[ $datos['familia'] ]['nombre'] . ' — ' . $datos['nombre'] ); ?></td>
							<td><?php echo $select( 'tratamientos[' . $slug . ']', $disp['tratamientos'][ $slug ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en $select. ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<?php submit_button( __( 'Guardar disponibilidad', 'cj-aluminios-b2b' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Visor ampliado de muestras (se registra temprano: el tema de bloques renderiza el contenido antes de wp_enqueue_scripts). */
	public function registrar_script(): void {
		$archivo = CJB2B_PATH . 'assets/js/cj-b2b-muestrario.js';

		wp_register_script(
			self::SCRIPT_HANDLE,
			CJB2B_URL . 'assets/js/cj-b2b-muestrario.js',
			array(),
			CJB2B_Frontend::version_archivo( $archivo ),
			true
		);
	}

	/* -------------------------------------------------------------- Datos */

	/**
	 * Familias de tratamiento con su ficha técnica.
	 */
	public static function familias(): array {
		return array(
			'pintados'   => array(
				'nombre'      => __( 'Pintados estándar', 'cj-aluminios-b2b' ),
				'descripcion' => __( 'Pintura poliéster en polvo aplicada electrostáticamente y horneada. Color parejo, gran variedad y la mejor relación costo / terminación.', 'cj-aluminios-b2b' ),
				'ficha'       => array(
					__( 'Proceso', 'cj-aluminios-b2b' )       => __( 'Pintura en polvo poliéster termoconvertible, curada en horno.', 'cj-aluminios-b2b' ),
					__( 'Durabilidad', 'cj-aluminios-b2b' )   => __( 'Alta resistencia a la intemperie, a los rayos UV y a la corrosión. No se descascara ni necesita repintado.', 'cj-aluminios-b2b' ),
					__( 'Terminaciones', 'cj-aluminios-b2b' ) => __( 'Brillante, semimate y microtexturado (disimula rayones y marcas de uso).', 'cj-aluminios-b2b' ),
					__( 'Mantenimiento', 'cj-aluminios-b2b' ) => __( 'Agua tibia con detergente neutro y paño suave, dos veces al año. Sin solventes ni abrasivos.', 'cj-aluminios-b2b' ),
				),
			),
			'anodizados' => array(
				'nombre'      => __( 'Anodizados', 'cj-aluminios-b2b' ),
				'descripcion' => __( 'Tratamiento electroquímico que engrosa la capa natural de óxido del aluminio. Aspecto metálico y la mayor dureza superficial.', 'cj-aluminios-b2b' ),
				'ficha'       => array(
					__( 'Proceso', 'cj-aluminios-b2b' )       => __( 'Oxidación anódica con coloreado electrolítico y sellado de la capa.', 'cj-aluminios-b2b' ),
					__( 'Durabilidad', 'cj-aluminios-b2b' )   => __( 'Capa integrada al metal: no se salta ni se pela. Muy buena respuesta en ambientes exigentes.', 'cj-aluminios-b2b' ),
					__( 'Terminaciones', 'cj-aluminios-b2b' ) => __( 'Brillo metálico satinado; el tono puede variar levemente entre partidas.', 'cj-aluminios-b2b' ),
					__( 'Mantenimiento', 'cj-aluminios-b2b' ) => __( 'Agua y detergente neutro. Evitar cal, cemento y ácidos durante la obra: manchan la capa anódica.', 'cj-aluminios-b2b' ),
				),
			),
			'madera'     => array(
				'nombre'      => __( 'Símil madera', 'cj-aluminios-b2b' ),
				'descripcion' => __( 'La calidez visual de la madera con la estabilidad del aluminio: no se hincha, no se pudre y no necesita barniz.', 'cj-aluminios-b2b' ),
				'ficha'       => array(
					__( 'Proceso', 'cj-aluminios-b2b' )       => __( 'Base de pintura en polvo y transferencia de la veta por sublimación.', 'cj-aluminios-b2b' ),
					__( 'Durabilidad', 'cj-aluminios-b2b' )   => __( 'Buena resistencia a la intemperie y a los rayos UV. La veta queda dentro de la capa de pintura.', 'cj-aluminios-b2b' ),
					__( 'Terminaciones', 'cj-aluminios-b2b' ) => __( 'Veteado mate; el dibujo de la veta varía de barra a barra, como en la madera real.', 'cj-aluminios-b2b' ),
					__( 'Mantenimiento', 'cj-aluminios-b2b' ) => __( 'Agua con detergente neutro y paño suave. Sin lijas, solventes ni lustramuebles.', 'cj-aluminios-b2b' ),
				),
			),
		);
	}

	/**
	 * Etiquetas de terminación superficial.
	 */
	public static function terminaciones(): array {
		return array(
			'brillante' => __( 'Brillante', 'cj-aluminios-b2b' ),
			'semimate'  => __( 'Semimate', 'cj-aluminios-b2b' ),
			'microtex'  => __( 'Microtexturado', 'cj-aluminios-b2b' ),
			'anodizado' => __( 'Metálico satinado', 'cj-aluminios-b2b' ),
			'veteado'   => __( 'Veteado mate', 'cj-aluminios-b2b' ),
		);
	}

	/**
	 * Paleta completa: slug => datos.
	 *
	 * - hex:         color base.
	 * - veta:        color de la veta (solo símil madera).
	 * - terminacion: clave de terminaciones().
	 * - acabado:     clave de CJB2B_Admin_Settings::acabados() con la que se
	 *                cotiza ('' = sin equivalencia directa, se consulta).
	 */
	/** Paleta con la disponibilidad actual en cada color (clave 'disponibilidad'). */
	public static function tratamientos(): array {
		$disp   = self::disponibilidad_guardada()['tratamientos'];
		$salida = array();

		foreach ( self::tratamientos_base() as $slug => $datos ) {
			$datos['disponibilidad'] = $disp[ $slug ] ?? 'pedido';
			$salida[ $slug ]         = $datos;
		}

		return $salida;
	}

	private static function tratamientos_base(): array {
		$p = static function ( string $nombre, string $hex, string $terminacion, string $acabado = '' ): array {
			return array(
				'nombre'      => $nombre,
				'familia'     => 'pintados',
				'hex'         => $hex,
				'veta'        => '',
				'terminacion' => $terminacion,
				'acabado'     => $acabado,
			);
		};

		$a = static function ( string $nombre, string $hex, string $acabado = '' ): array {
			return array(
				'nombre'      => $nombre,
				'familia'     => 'anodizados',
				'hex'         => $hex,
				'veta'        => '',
				'terminacion' => 'anodizado',
				'acabado'     => $acabado,
			);
		};

		$m = static function ( string $nombre, string $hex, string $veta ): array {
			return array(
				'nombre'      => $nombre,
				'familia'     => 'madera',
				'hex'         => $hex,
				'veta'        => $veta,
				'terminacion' => 'veteado',
				'acabado'     => 'simil-madera',
			);
		};

		return array(
			// Pintados estándar.
			'blanco'                  => $p( 'Blanco', '#F4F4F0', 'semimate', 'blanco' ), // Solo se vende semimate.
			'negro'                   => $p( 'Negro', '#1B1B1D', 'semimate', 'negro' ),
			'negro-microtex'          => $p( 'Negro Microtex', '#232325', 'microtex', 'negro' ),
			'gris-oscuro-brillante'   => $p( 'Gris Oscuro Brillante', '#3A4045', 'brillante' ),
			'gris-oscuro-microtex'    => $p( 'Gris Oscuro Microtex', '#3D4246', 'microtex' ),
			'gris-oscuro-semimate'    => $p( 'Gris Oscuro S/Mate', '#42474B', 'semimate' ),
			'gris-medio'              => $p( 'Gris Medio', '#7D8286', 'semimate' ),
			'gris-perla'              => $p( 'Gris Perla', '#B6B9B3', 'semimate' ),
			'beige-tobago'            => $p( 'Beige Tobago', '#C9B79C', 'semimate' ),
			'bronce'                  => $p( 'Bronce', '#5B4733', 'semimate', 'bronce' ),
			'marron'                  => $p( 'Marrón', '#46332A', 'semimate' ),
			'marron-especial'         => $p( 'Marrón Especial', '#5E4336', 'semimate' ),
			'verde-ingles'            => $p( 'Verde Inglés', '#22382B', 'semimate' ),
			'verde-noche'             => $p( 'Verde Noche', '#17271F', 'semimate' ),

			// Anodizados.
			'anodizado-natural'       => $a( 'Natural', '#C6C9CC' ),
			'anodizado-champagne'     => $a( 'Champagne', '#D3C3A2', 'anodizado-champagne' ),
			'anodizado-bronce-claro'  => $a( 'Bronce Claro', '#A18662' ),
			'anodizado-bronce-oscuro' => $a( 'Bronce Oscuro', '#5F4B37' ),
			'anodizado-peltre'        => $a( 'Peltre', '#84847E', 'anodizado-peltre' ),
			'anodizado-negro'         => $a( 'Negro Anodizado', '#2B2B2D', 'anodizado-negro' ),

			// Símil madera.
			'roble-claro-e7'          => $m( 'Roble Claro E-7', '#C49A62', '#98703D' ),
			'guindo-d7'               => $m( 'Guindo D-7', '#7C402B', '#54261A' ),
			'nogal-b7'                => $m( 'Nogal B-7', '#6C4B2F', '#442B18' ),
			'douglas-g8'              => $m( 'Douglas G-8', '#B8773F', '#884E22' ),
			'cedro-c8'                => $m( 'Cedro C-8', '#A75F33', '#793E1C' ),
			'cedro-c7'                => $m( 'Cedro C-7', '#95512C', '#693418' ),
			'cerezo-g7'               => $m( 'Cerezo G-7', '#9D5B3D', '#6D3622' ),
		);
	}

	public static function tratamiento( string $slug ): ?array {
		$todos = self::tratamientos();
		return $todos[ $slug ] ?? null;
	}

	/** Tratamiento por defecto del simulador. */
	public static function slug_default(): string {
		return 'blanco';
	}

	/** Tratamientos agrupados por familia: familia => [ slug => datos ]. */
	public static function por_familia(): array {
		$grupos = array_fill_keys( array_keys( self::familias() ), array() );

		// Dentro de cada familia, primero lo que hay en stock (orden estable).
		$peso = array_flip( array_keys( self::disponibilidades() ) );

		foreach ( self::tratamientos() as $slug => $datos ) {
			$grupos[ $datos['familia'] ][ $slug ] = $datos;
		}

		foreach ( $grupos as $familia => $items ) {
			$orden = array_keys( $items );
			uksort(
				$items,
				static function ( $a, $b ) use ( $items, $peso, $orden ) {
					$diferencia = $peso[ $items[ $a ]['disponibilidad'] ] <=> $peso[ $items[ $b ]['disponibilidad'] ];
					return 0 !== $diferencia ? $diferencia : array_search( $a, $orden, true ) <=> array_search( $b, $orden, true );
				}
			);
			$grupos[ $familia ] = $items;
		}

		return $grupos;
	}

	/** "Símil madera — Nogal B-7" (para mensajes y resúmenes). */
	public static function nombre_completo( string $slug ): string {
		$datos = self::tratamiento( $slug );

		if ( ! $datos ) {
			return '';
		}

		return self::familias()[ $datos['familia'] ]['nombre'] . ' — ' . $datos['nombre'];
	}

	/** Paleta lista para pasar a JavaScript (simulador). */
	public static function para_js(): array {
		$salida = array();

		foreach ( self::tratamientos() as $slug => $datos ) {
			$salida[ $slug ] = array(
				'nombre'      => $datos['nombre'],
				'familia'     => $datos['familia'],
				'hex'         => $datos['hex'],
				'veta'        => $datos['veta'],
				'terminacion' => $datos['terminacion'],
			);
		}

		return $salida;
	}

	/* ------------------------------------------------- Muestra en CSS puro */

	/**
	 * Aclara (factor > 0) u oscurece (factor < 0) un color HEX. Factor en -1..1.
	 */
	public static function ajustar_color( string $hex, float $factor ): string {
		$hex = ltrim( $hex, '#' );

		if ( 6 !== strlen( $hex ) || ! ctype_xdigit( $hex ) ) {
			return '#888888';
		}

		$salida = '#';

		foreach ( str_split( $hex, 2 ) as $canal ) {
			$valor   = hexdec( $canal );
			$valor   = $factor >= 0 ? $valor + ( 255 - $valor ) * $factor : $valor * ( 1 + $factor );
			$salida .= str_pad( dechex( (int) max( 0, min( 255, round( $valor ) ) ) ), 2, '0', STR_PAD_LEFT );
		}

		return $salida;
	}

	/**
	 * Declaraciones CSS (background) que dibujan la muestra de un tratamiento
	 * sin imágenes: brillo para pintados, degradado metálico para anodizados
	 * y veta repetible para símil madera. Solo usa valores de la paleta.
	 */
	public static function estilo_muestra( array $datos ): string {
		$hex = $datos['hex'];

		if ( 'madera' === $datos['familia'] ) {
			$veta  = '' !== $datos['veta'] ? $datos['veta'] : self::ajustar_color( $hex, -0.3 );
			$clara = self::ajustar_color( $hex, 0.14 );

			return 'background-color:' . $hex . ';background-image:'
				. 'repeating-linear-gradient(91deg,' . $veta . 'cc 0 1px,transparent 1px 7px),'
				. 'repeating-linear-gradient(88.5deg,' . $veta . '80 0 2px,transparent 2px 19px),'
				. 'repeating-linear-gradient(92deg,' . $clara . '66 0 3px,transparent 3px 31px),'
				. 'linear-gradient(90deg,' . $hex . ',' . self::ajustar_color( $hex, -0.12 ) . ' 45%,' . $clara . ' 70%,' . $hex . ');';
		}

		if ( 'anodizados' === $datos['familia'] ) {
			return 'background-color:' . $hex . ';background-image:'
				. 'repeating-linear-gradient(90deg,rgba(255,255,255,.07) 0 1px,transparent 1px 3px),'
				. 'linear-gradient(105deg,'
				. self::ajustar_color( $hex, -0.22 ) . ' 0%,'
				. self::ajustar_color( $hex, 0.30 ) . ' 24%,'
				. $hex . ' 44%,'
				. self::ajustar_color( $hex, 0.18 ) . ' 62%,'
				. self::ajustar_color( $hex, -0.26 ) . ' 84%,'
				. $hex . ' 100%);';
		}

		$brillo = array(
			'brillante' => '.42',
			'semimate'  => '.16',
			'microtex'  => '.07',
		);
		$alfa   = $brillo[ $datos['terminacion'] ] ?? '.16';
		$capas  = 'linear-gradient(135deg,rgba(255,255,255,' . $alfa . ') 0%,rgba(255,255,255,0) 48%,rgba(0,0,0,.16) 100%)';
		$tamano = '';

		if ( 'microtex' === $datos['terminacion'] ) {
			$capas  = 'radial-gradient(rgba(255,255,255,.13) 0.8px,transparent 1px),' . $capas;
			$tamano = 'background-size:4px 4px,100% 100%;';
		}

		return 'background-color:' . $hex . ';background-image:' . $capas . ';' . $tamano;
	}

	/* ---------------------------------------------------------- Shortcode */

	public function render_shortcode( $atts = array() ): string {
		$url_simulador = class_exists( 'CJB2B_Institutional_Pages' ) ? CJB2B_Institutional_Pages::url( 'simulador' ) : '';
		$terminaciones = self::terminaciones();
		$grupos        = self::por_familia();
		$acabados      = CJB2B_Admin_Settings::acabados();

		wp_enqueue_script( self::SCRIPT_HANDLE );

		ob_start();
		?>
		<div class="cj-b2b cj-muestrario alignwide">
			<p class="cj-muestrario__intro">
				<?php esc_html_e( 'Todos los perfiles de CJ Aluminios pueden pedirse en cualquiera de estos tratamientos. Los marcados "En stock" salen en el momento; los "A pedido" se fabrican cada tanto, consultanos el plazo. Los colores en pantalla son orientativos y el tono puede variar levemente entre partidas: pedinos la muestra física antes de definir una obra.', 'cj-aluminios-b2b' ); ?>
			</p>

			<nav class="cj-nav" aria-label="<?php esc_attr_e( 'Familias de tratamiento', 'cj-aluminios-b2b' ); ?>">
				<?php foreach ( self::familias() as $clave => $familia ) : ?>
					<a class="cj-chip" href="#cj-familia-<?php echo esc_attr( $clave ); ?>"><?php echo esc_html( $familia['nombre'] ); ?> (<?php echo esc_html( (string) count( $grupos[ $clave ] ) ); ?>)</a>
				<?php endforeach; ?>
			</nav>

			<?php foreach ( self::familias() as $clave => $familia ) : ?>
				<section class="cj-familia" id="cj-familia-<?php echo esc_attr( $clave ); ?>">
					<h2 class="cj-familia__titulo"><?php echo esc_html( $familia['nombre'] ); ?></h2>
					<p class="cj-familia__desc"><?php echo esc_html( $familia['descripcion'] ); ?></p>

					<ul class="cj-muestras">
						<?php foreach ( $grupos[ $clave ] as $slug => $datos ) : ?>
							<li class="cj-muestra">
								<button type="button" class="cj-muestra__color" style="<?php echo esc_attr( self::estilo_muestra( $datos ) ); ?>"
									data-cj-muestra="<?php echo esc_attr( $slug ); ?>"
									data-nombre="<?php echo esc_attr( $datos['nombre'] ); ?>"
									data-familia="<?php echo esc_attr( $familia['nombre'] ); ?>"
									data-descripcion="<?php echo esc_attr( $familia['descripcion'] ); ?>"
									data-terminacion="<?php echo esc_attr( $terminaciones[ $datos['terminacion'] ] ?? '' ); ?>"
									data-disponibilidad="<?php echo esc_attr( $datos['disponibilidad'] ); ?>"
									data-disponibilidad-texto="<?php echo esc_attr( self::disponibilidades()[ $datos['disponibilidad'] ] ?? '' ); ?>"
									data-cotiza="<?php echo esc_attr( '' !== $datos['acabado'] && isset( $acabados[ $datos['acabado'] ] ) ? $acabados[ $datos['acabado'] ] : __( 'A consultar', 'cj-aluminios-b2b' ) ); ?>"
									data-simulador="<?php echo esc_attr( '' !== $url_simulador ? add_query_arg( 'tratamiento', $slug, $url_simulador ) : '' ); ?>"
									aria-label="<?php echo esc_attr( sprintf( /* translators: %s: nombre del color */ __( 'Ampliar muestra %s', 'cj-aluminios-b2b' ), $datos['nombre'] ) ); ?>">
									<span class="cj-muestra__lupa" aria-hidden="true"></span>
								</button>
								<span class="cj-muestra__cuerpo">
									<?php echo self::sello_html( $datos['disponibilidad'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado en sello_html(). ?>
									<strong class="cj-muestra__nombre"><?php echo esc_html( $datos['nombre'] ); ?></strong>
									<span class="cj-muestra__meta">
										<?php echo esc_html( $terminaciones[ $datos['terminacion'] ] ?? '' ); ?>
									</span>
									<?php if ( '' !== $url_simulador ) : ?>
										<a class="cj-btn cj-btn--ghost cj-muestra__btn" href="<?php echo esc_url( add_query_arg( 'tratamiento', $slug, $url_simulador ) ); ?>">
											<?php esc_html_e( 'Probar este color en el Simulador', 'cj-aluminios-b2b' ); ?>
										</a>
									<?php endif; ?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>

					<div class="cj-desglose cj-ficha">
						<p class="cj-desglose__titulo"><?php esc_html_e( 'Ficha técnica', 'cj-aluminios-b2b' ); ?> — <?php echo esc_html( $familia['nombre'] ); ?></p>
						<table>
							<tbody>
								<?php foreach ( $familia['ficha'] as $etiqueta => $texto ) : ?>
									<tr>
										<th scope="row"><?php echo esc_html( $etiqueta ); ?></th>
										<td><?php echo esc_html( $texto ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php endforeach; ?>

			<dialog class="cj-visor" data-cj-visor aria-labelledby="cj-visor-nombre">
				<div class="cj-visor__caja">
					<div class="cj-visor__muestra" data-cj-visor-muestra>
						<span class="cj-visor__brillo" aria-hidden="true"></span>
						<span class="cj-sello cj-visor__sello" data-cj-visor-terminacion></span>
					</div>
					<div class="cj-visor__info">
						<p class="cj-visor__familia" data-cj-visor-familia></p>
						<h2 class="cj-visor__nombre" id="cj-visor-nombre" data-cj-visor-nombre></h2>
						<dl class="cj-visor__datos">
							<dt><?php esc_html_e( 'Disponibilidad', 'cj-aluminios-b2b' ); ?></dt>
							<dd><span class="cj-disp" data-cj-visor-disp></span></dd>
							<dt><?php esc_html_e( 'Terminación', 'cj-aluminios-b2b' ); ?></dt>
							<dd data-cj-visor-term></dd>
							<dt><?php esc_html_e( 'Se cotiza como', 'cj-aluminios-b2b' ); ?></dt>
							<dd data-cj-visor-cotiza></dd>
						</dl>
						<p class="cj-visor__desc" data-cj-visor-desc></p>
						<p class="cj-visor__aviso"><?php esc_html_e( 'Color orientativo en pantalla; el tono puede variar levemente entre partidas. Pedí la muestra física antes de definir la obra.', 'cj-aluminios-b2b' ); ?></p>
						<div class="cj-visor__acciones">
							<a class="cj-btn" href="#" data-cj-visor-simulador><?php esc_html_e( 'Probar en el Simulador', 'cj-aluminios-b2b' ); ?></a>
							<span class="cj-visor__nav">
								<button type="button" class="cj-btn cj-btn--ghost" data-cj-visor-prev aria-label="<?php esc_attr_e( 'Muestra anterior', 'cj-aluminios-b2b' ); ?>">&larr;</button>
								<span class="cj-mono cj-visor__pos" data-cj-visor-pos></span>
								<button type="button" class="cj-btn cj-btn--ghost" data-cj-visor-next aria-label="<?php esc_attr_e( 'Muestra siguiente', 'cj-aluminios-b2b' ); ?>">&rarr;</button>
							</span>
						</div>
					</div>
					<button type="button" class="cj-visor__cerrar" data-cj-visor-cerrar aria-label="<?php esc_attr_e( 'Cerrar', 'cj-aluminios-b2b' ); ?>">&times;</button>
				</div>
			</dialog>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
