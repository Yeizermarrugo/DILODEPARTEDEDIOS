# TODO — SEO (guardado 2026-12-25)

Rama 1 `feat/seo-metadata`: fusionada (PR #385) y ya en producción.
Reglas: rama nueva desde `main` actualizado, con tests, sin commit ni push. Títulos de publicaciones SIEMPRE en mayúsculas.

## A mano, tras la rama 1
- [ ] Google Search Console: reenviar `sitemap.xml` y pedir indexar inicio + 2 o 3 publicaciones.
- [ ] Prueba de resultados enriquecidos de Google: pegar un devocional, un estudio y un episodio de serie.
- [ ] Compartir una publicación por WhatsApp y revisar título, descripción e imagen.
- [ ] Revisar las descripciones de páginas fijas en `app/Support/Seo.php` (constante `PAGES`).

## Rama 2: estructura y velocidad. Hecha en `feat/seo-headings-speed`, falta revisar y fusionar
- [x] Un solo `H1` por página, sin cambiar el aspecto (antes: 18 en `/devocionales`, 6 en inicio):
  - Logo en `Header.tsx`: de `h1` a otra etiqueta. Revisar que `main.css` y `header.css` no dependan de `h1`.
  - Tarjetas en `CardNew.tsx`: de `h1.title` a `h2`/`h3`. Revisar los CSS que apunten a `h1`.
  - Inicio: al quitar el `h1` del logo, dejar uno propio que describa el sitio.
- [ ] Portada más rápida en celular en `DevocionalDetailsPage.tsx` (medido: 3,4 s; meta: menos de 2,5 s). `dd-hero__bg` es fondo CSS y se descubre tarde: precargar la imagen desde `app.blade.php`. Precarga hecha: en local, de 3,2 s a 2,6 s. En producción: 3,2 s.
- [ ] Portada mediana (960 px) en celulares, rama `feat/responsive-cover`: en local, 2,3 s. Tras publicar, ejecutar en producción `php artisan images:optimize-backfill --variants-only --dry-run`, luego sin `--dry-run`, y volver a medir.
- [x] `/contacto`: evitar el salto al cargar (CLS medido 0,116; meta: menos de 0,1).
- [x] Enlaces: las filas de estudios (`LibroList.tsx`) abren con `router.visit`, no con `<a href>`. Cambiarlas a enlaces reales y revisar inicio y `/series`.
- [x] Comparar capturas antes/después y volver a medir en modo celular lento.

## Rama 3: contenido incluido en el HTML
- [ ] Hoy la página llega vacía y el texto aparece con JavaScript. Google suele leerlo; otros buscadores y asistentes de IA, a menudo no.
- [ ] Decidir antes de programar:
  - SSR de Inertia: completo, pero necesita un proceso Node; medir memoria y coste en Laravel Cloud (ver sección de costos).
  - Alternativa ligera: que Laravel incluya título y texto de la publicación en el HTML inicial.
- [ ] Si se elige SSR: `INERTIA_SSR_ENABLED` está apagado por defecto y `ssr.tsx` necesita revisión.

## Defecto suelto
- [ ] `Edit.tsx:76`: el enlace de un episodio usa `ensenanza_id`; la ruta `/series/{id}` espera el id del episodio. Comprobar y corregir a `dev.id`.

---

# TODO — Reducir costo Laravel Cloud (pendiente 2026-09-30)

Contexto: factura proyectada ~$15.6/mes (antes <$10). Valkey huérfano `learnhub_lms_main` (Pro 250 MB) ya eliminado 2026-09-29.

## Panel Laravel Cloud
- [ ] Revisar invoice preview: línea "Laravel Valkey" no debe crecer más de $1.81.
- [ ] Database: cambiar Compute de Flex 512 MiB **legacy** a nuevo Flex (precio ≤ $6/mes). Reinicia DB <1 min → hacerlo de madrugada.
- [ ] Database: luego activar **Scale to zero**.
- [ ] Database: desactivar **public endpoint** si no se usa cliente externo (TablePlus/DBeaver).
- [ ] App cluster: eliminar background process `php artisan schedule:work` (se duerme con la app → tareas 3AM/6AM no corren).
- [ ] App cluster: activar toggle **Scheduler** (despierta app para tareas programadas).
- [ ] App cluster: mantener `queue:work` (GenerateDevocionalAudio, TrackDevocionalView).
- [ ] Verificar que correos de publicación y push lleguen a hora correcta tras el cambio.

## Código (rama nueva, no tocar main directo)
- [ ] `routes/console.php`: cron `0-59 3 * * 1,3,5` → `*/10 3 * * 1,3,5` y `0-59 6 * * 1,3,5` → `*/10 6 * * 1,3,5`. Comandos idempotentes (`hidden`, `notificado_at`); 60 ejecuciones/hora mantienen app+DB despiertas. Actualizar comentarios.
