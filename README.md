# Schedule for LibreTime

Plugin de WordPress que muestra la **programación** y lo que suena **en directo** en una emisora [LibreTime](https://libretime.org), integrado en el tema de la web. Sin iframes.

Basta con escribir la dirección del servidor LibreTime (por ejemplo `radio.example.com`): el plugin detecta solo el nombre de la emisora, el logo, la zona horaria, los streams, la programación y la canción que suena, usando la API pública de LibreTime.

![Programación y bloque «En directo»](.wordpress-org/screenshot-1.png)

## Funciones

- **Programación** en cuatro diseños: parrilla horaria (semana actual y siguiente, como una guía de TV), lista por días, semana en columnas y «próximos programas».
- **En directo**: programa actual, canción que suena, siguiente programa y botón de play. Se actualiza solo.
- **Bloques de Gutenberg** («LibreTime Schedule» y «LibreTime On Air») con vista previa, también en zonas de widgets.
- **Shortcodes** para temas clásicos y maquetadores: `[libretime_schedule]` y `[libretime_now]`.
- **Ocultar programas de relleno** (p. ej. «Musica 03:00») con una casilla o con patrones como `Musica*`.
- **Caché en el servidor**: los visitantes nunca consultan LibreTime. Si la emisora se cae, se sigue mostrando la última copia buena.
- **Horas correctas para todos**: se piden y se muestran en la zona horaria de la emisora, sea cual sea la del visitante.
- **Compatible con caché de página**: un script mínimo (sin dependencias) mantiene al día la marca «En directo».
- **SEO**: datos schema.org `BroadcastEvent`.
- **Feed iCalendar** para suscribirse a la programación: `/wp-json/sflt/v1/schedule.ics`.
- **Endpoints JSON**: `/wp-json/sflt/v1/schedule` y `/wp-json/sflt/v1/now`.
- **Idiomas**: inglés, castellano y euskera.

## Requisitos

- WordPress 6.3 o superior y PHP 7.4 o superior.
- Un servidor LibreTime con el acceso público a la programación activado (en LibreTime: *Settings → General*, «Public LibreTime API» / «Allow remote websites to access schedule info»).

## Instalación

1. Descarga el zip de la [última release](../../releases) (o clona el repositorio en `wp-content/plugins/schedule-for-libretime`).
2. En WordPress: *Plugins → Añadir nuevo → Subir plugin*, y actívalo.
3. Ve a *Ajustes → Programación LibreTime* (*LibreTime Schedule* si tu WordPress está en inglés), escribe la dirección de tu LibreTime y guarda. Debajo verás todo lo que ha detectado.
4. Desmarca los programas de relleno que no quieras mostrar, o añade un patrón como `Musica*`.
5. Si tu web usa https y LibreTime anuncia un stream `http://` (lo típico con Icecast en el puerto 8000), indica una dirección `https://` del mismo stream en «Stream del botón de play»; si no, los navegadores lo bloquean.
6. Añade los bloques o los shortcodes donde quieras.

## Shortcodes

```text
[libretime_schedule]
[libretime_schedule layout="upcoming" limit="5"]
[libretime_schedule layout="week" days="7" show_description="1"]
[libretime_now]
```

| `[libretime_schedule]` | Valores | Por defecto |
|---|---|---|
| `layout` | `list`, `week`, `upcoming`, `grid` (parrilla) | `list` |
| `days` | 1–14 | 7 |
| `limit` | máximo de programas (0 = sin límite) | 0 (5 en `upcoming`) |
| `title` | título opcional | |
| `show_end`, `show_description`, `show_images`, `show_empty`, `link`, `hide_past` | 0 / 1 | 1, 0, 0, 1, 1, 1 |
| `heading` | `h2`–`h6`, `p` | `h3` |
| `class` | clases CSS extra | |
| `weeks` (parrilla) | `2` = esta semana y la siguiente, `1` = solo esta | 2 |
| `day_start` (parrilla) | `auto` o la hora a la que empieza el día de emisión (0–23) | `auto` |
| `timezone_note` (parrilla) | 0 / 1: mostrar la nota de horario debajo (el texto se cambia en los ajustes) | 1 |

La parrilla empieza el día de emisión al acabar el hueco de la madrugada, así que un programa que pasa de medianoche se queda en la columna del día en que empezó. Los tramos largos sin programas se dibujan comprimidos, y en espacios estrechos (móvil, barra lateral) se convierte en una lista por días. La altura de cada hora se puede ajustar con las variables CSS `--sflt-hour` y `--sflt-hour-gap`.

| `[libretime_now]` | Valores | Por defecto |
|---|---|---|
| `show_track`, `show_next`, `show_image`, `show_player` | 0 / 1 | 1, 1, 0, 1 |
| `align` | `left`, `center`, `right` | `left` |
| `design` | vacío (estándar) o `pill` (pastilla) | |
| `shape` | forma de la pastilla: `rounded` (esquinas redondeadas) o `capsule` | `rounded` |
| `background`, `text` | colores de la pastilla, p. ej. `#1d2327` (en los bloques, se eligen en Estilos) | |
| `refresh` | segundos entre actualizaciones (0 = nunca, mínimo 15) | 60 |
| `label` | sustituye a «En directo» | |
| `class` | clases CSS extra | |

## Personalizar el aspecto

El HTML hereda la tipografía y los colores del tema. El color de acento sale de los ajustes o, si se deja vacío, de la paleta del tema (temas de bloques: un color llamado `primary`, `accent` o `accent-1`); el texto encima es blanco, o casi negro si el acento es muy claro. Se pueden sobrescribir estas variables CSS en `.sflt`: `--sflt-accent`, `--sflt-accent-text`, `--sflt-muted`, `--sflt-line` y `--sflt-gap`. Clases útiles: `.sflt-item.is-live`, `.sflt-day.is-today` y `.sflt-now.is-live`.

## Licencia

[GPL-2.0-or-later](LICENSE). LibreTime es una marca de sus respectivos propietarios; este plugin no está afiliado ni respaldado por el proyecto LibreTime.
