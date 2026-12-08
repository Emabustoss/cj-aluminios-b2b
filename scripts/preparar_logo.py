"""Prepara el logo de CJ Aluminios para la web.

Toma una imagen del logo sobre fondo liso (foto, captura o exportación) y
genera en assets/img/logo/:

  - cj-logo.png         el logo con fondo transparente y recortado (encabezado).
  - cj-logo-blanco.png  la misma silueta en blanco (pie petróleo).

El color de fondo se toma de las 4 esquinas; los bordes quedan suaves
(transparencia proporcional a la diferencia con el fondo).

Uso (desde la carpeta del plugin; requiere `pip install pillow`):
    python scripts/preparar_logo.py ruta/al/logo.jpg
    python scripts/preparar_logo.py logo.jpg --umbral 60   # fondo con ruido/sombra
"""

from __future__ import annotations

import argparse
import sys
from pathlib import Path

from PIL import Image, ImageChops

RAIZ = Path(__file__).resolve().parent.parent
SALIDA = RAIZ / "assets" / "img" / "logo"
ALTO_MAX = 240  # px: el encabezado lo muestra a 40 px, alcanza para pantallas 3x/6x.


def color_fondo(img: Image.Image) -> tuple[int, int, int]:
    w, h = img.size
    esquinas = [img.getpixel(p) for p in ((0, 0), (w - 1, 0), (0, h - 1), (w - 1, h - 1))]
    return tuple(sorted(c[i] for c in esquinas)[1] for i in range(3))  # mediana baja por canal


def quitar_fondo(img: Image.Image, umbral: int) -> Image.Image:
    rgb = img.convert("RGB")
    fondo = Image.new("RGB", rgb.size, color_fondo(rgb))
    dif = ImageChops.difference(rgb, fondo).convert("L")
    # 0..umbral/4 -> transparente, umbral -> opaco, en el medio un degradé (bordes suaves).
    bajo = umbral // 4
    alfa = dif.point(lambda v: 0 if v <= bajo else 255 if v >= umbral else int((v - bajo) * 255 / (umbral - bajo)))
    salida = rgb.copy()
    salida.putalpha(alfa)
    caja = alfa.getbbox()
    if not caja:
        sys.exit("No se encontró el logo: ¿la imagen es de un solo color?")
    m = 4
    caja = (max(caja[0] - m, 0), max(caja[1] - m, 0), min(caja[2] + m, rgb.width), min(caja[3] + m, rgb.height))
    return salida.crop(caja)


def main() -> int:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("imagen", type=Path)
    ap.add_argument("--umbral", type=int, default=40, help="diferencia con el fondo para ser 100%% opaco (def. 40)")
    args = ap.parse_args()

    logo = quitar_fondo(Image.open(args.imagen), max(8, args.umbral))
    if logo.height > ALTO_MAX:
        logo = logo.resize((round(logo.width * ALTO_MAX / logo.height), ALTO_MAX), Image.LANCZOS)

    blanco = Image.new("RGBA", logo.size, (255, 255, 255, 0))
    blanco.putalpha(logo.getchannel("A"))

    SALIDA.mkdir(parents=True, exist_ok=True)
    logo.save(SALIDA / "cj-logo.png", optimize=True)
    blanco.save(SALIDA / "cj-logo-blanco.png", optimize=True)
    print(f"Listo: {SALIDA / 'cj-logo.png'} y cj-logo-blanco.png ({logo.width}x{logo.height} px)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
