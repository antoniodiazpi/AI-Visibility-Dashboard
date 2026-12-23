# TrailSEO AI Visibility

**Descubre qué tres contenidos revisar esta semana, por qué y qué hacer con ellos, sin crear ninguna cuenta. Conecta Mencoro para seguir también tu marca en las respuestas de IA.**

🇬🇧 **[Read in English](README.md)** · 📖 **[Documentación completa](docs/es/README.md)**

## Sin cuenta

- **Hasta tres contenidos que revisar cada semana**, con un motivo concreto y acciones: editar, preparar guion, aplazar 7 días o marcar como revisado.
- **Revisión editorial** en los listados y en los dos editores, con la evidencia de cada comprobación. Nunca ejecuta shortcodes ni bloques dinámicos.
- **Reutilizar** una entrada como vídeo vertical, vídeo explicativo, carrusel, newsletter o publicación social, para editar, copiar o descargar en TXT.
- **Ver qué páginas enseña la IA de Google sin clics**, a partir del informe que exportas de Search Console, y qué añadir a cada una.

Todo se hace en tu propio servidor: no se envía nada ni se cambia ningún artículo. Está en su propio panel, **TrailSEO AI** en el menú de WordPress, y en el widget del Escritorio. Son observaciones sobre cómo está construido el contenido, no una nota de visibilidad. Empieza por la [guía de la 2.0](docs/es/guia-2.0.md).

## Con una cuenta de Mencoro (opcional)

Plugin gratuito para WordPress que añade un widget de **Visibilidad en IA** al Escritorio, con los datos de tu proyecto de [Mencoro](https://mencoro.com/). Las métricas de GEO (optimización para motores generativos) suelen vivir en una herramienta aparte que nadie abre. Este plugin las pone donde el dueño de la web, sus editores y tus clientes ya miran cada día.

<p align="center"><img src="docs/widget.png" alt="Widget de Visibilidad en IA en el Escritorio de WordPress con cuota de voz, tasa de mención, posición media, positividad, evolución, competidores, tono, fuentes citadas y consultas que más se mueven" width="460"></p>

<sub>Captura con datos de ejemplo.</sub>

## Qué muestra

| | |
|---|---|
| **Cuota de voz** | Tu parte de las menciones de marca en las respuestas de IA, frente a los competidores que sigues. |
| **Tasa de mención** | De todas las respuestas de IA comprobadas, cuántas mencionan tu marca. |
| **Posición media** | En qué lugar de la respuesta apareces (cuanto más bajo, mejor). |
| **Positividad** | Tono de las menciones, de 0 a 100. |
| **Evolución** | Cuota de voz día a día (semana a semana en 90 días). |
| **Tú y tus competidores** | Cuota de voz comparada. |
| **Tono de las menciones** | Reparto entre positivas, neutras y negativas. |
| **Fuentes que cita la IA** | Los dominios en los que se apoyan las respuestas para tus temas. Tu web aparece marcada y, si no está, el widget te lo dice. |
| **Consultas que más se mueven** | Los prompts seguidos que más cuota de voz ganan y pierden. |

Cada cifra lleva su cambio respecto al periodo anterior de la misma duración (▲ mejora, ▼ empeora, siempre con número, nunca solo con color). Desde el propio widget cambias entre 7, 28 y 90 días.

Motores: ChatGPT, Claude, Perplexity, Google AI Overviews y Google Modo IA, los que siga tu proyecto en Mencoro. Los resultados clásicos de Google y Shopping se dejan fuera a propósito.

## Requisitos

- WordPress 6.5 o superior y PHP 7.4 o superior.
- Opcional, para ver cómo te mencionan las IA: una cuenta de Mencoro con un proyecto y una **clave de API** (Mencoro → menú de usuario → *API keys*). Basta con el permiso `read` (lectura).

## Instalación

1. Descarga el zip de la última versión (o clona este repositorio en `wp-content/plugins/trailseo-ai-visibility`).
2. En WordPress, ve a **Plugins → Añadir nuevo → Subir plugin**, sube el zip y actívalo.
3. Para conectar Mencoro (opcional), entra en **Ajustes → Visibilidad en IA → Mencoro**, pega tu clave y pulsa **Guardar y comprobar la conexión**.
4. Elige tu proyecto, guarda y abre el **Escritorio**.

**¿Vienes de la 1.0.0 o la 1.0.1 instalada desde GitHub?** En la 1.0.2 el plugin cambió de nombre y ahora vive en la carpeta `trailseo-ai-visibility`. Desactiva la versión antigua, instala y activa la nueva (se conservan los ajustes) y borra a mano la carpeta antigua `ai-visibility-dashboard`. No uses **Borrar** con la versión antigua: eliminaría los ajustes que comparten las dos.

<p align="center"><img src="docs/settings.png" alt="Ajustes generales: quién ve el widget, qué contenido se analiza y la columna Revisión editorial" width="720"></p>

## Para agencias

- **Enséñaselo al cliente sin darle la clave.** En *Quién ve el widget*, elige *Editores y administradores*: los editores del cliente ven su visibilidad en IA, pero solo los administradores entran en los ajustes.
- **Saca la clave de la base de datos.** Defínela en `wp-config.php` y el campo desaparece de los ajustes:

  ```php
  define( 'MENCORO_API_KEY', 'mencoro_sk_…' );
  ```

  También vale una variable de entorno `MENCORO_API_KEY`.
- Una misma clave de Mencoro puede leer varias organizaciones: el selector agrupa los proyectos por organización, así que cada web de cliente apunta a su propio proyecto.

## Privacidad y seguridad

- El plugin solo se comunica con `api.mencoro.com`, con tu clave y con peticiones de **solo lectura**. Nunca crea, cambia ni borra nada en Mencoro.
- No envía nada sobre tu web ni tus visitantes, no añade nada a la parte pública y no carga scripts externos. El widget funciona sin JavaScript; un pequeño script local en la pantalla del plugin y en los editores solo ahorra clics.
- La clave nunca se vuelve a mostrar en la página (solo sus cuatro últimos caracteres) y la opción que la guarda no se carga automáticamente.
- Los datos se consideran recientes durante 6 horas (Mencoro revisa casi todas las consultas una vez al día). Cada actualización hace 7 peticiones a la API.
- **El Escritorio nunca espera a Mencoro si tiene algo que mostrar.** Las cifras desactualizadas se muestran con su antigüedad mientras una única actualización en segundo plano (WP-Cron) trae las nuevas. Si Mencoro va lento o está caído, se mantienen las últimas cifras válidas; el plugin respeta `Retry-After` y espera de 1 a 30 minutos ante otros errores. Nunca hay dos actualizaciones a la vez.
- Los mensajes de error nunca copian lo que respondió la API, no se siguen redirecciones y cada campo se comprueba antes de mostrarlo.
- Al desinstalar se borran los ajustes, la clave, las cifras guardadas y las actualizaciones programadas, en todos los sitios de una red.

## Para desarrolladores

| Hook / constante | Para qué sirve |
|---|---|
| `MENCORO_API_KEY` (constante o variable de entorno) | Clave de API; tiene prioridad sobre la guardada. |
| `aivd_widget_capability` (filtro) | Permiso necesario para ver el widget. Por defecto `manage_options`, o `edit_others_posts` si se permite a los editores. |
| `aivd_cache_ttl` (filtro) | Cuánto tiempo se consideran recientes las cifras, en segundos. Por defecto `6 * HOUR_IN_SECONDS`. |
| `aivd_http_timeout` (filtro) | Segundos de espera por respuesta (2–30). Por defecto 10. |
| `aivd_refresh_budget` (filtro) | Segundos que puede esperar una actualización en total: 12 si alguien espera a la página, 25 en segundo plano. |
| `aivd_api_base` (filtro) / `AIVD_API_BASE` (constante) | URL base de la API, por ejemplo para probar contra un servidor simulado. Debe ser HTTPS, o HTTP en localhost. |

Rutas que usa (todas `GET`, ver la [documentación de la API de Mencoro](https://mencoro.com/api-docs/)): `me`, `organizations`, `projects`, `projects/{id}`, `available-filters`, `metrics`, `timeseries`, `cited-sources`, `metrics/movers`.

Normas de código, PHPCompatibility (PHP 7.4+) y una batería PHPUnit sobre la librería de tests de WordPress se ejecutan en CI; consulta [CONTRIBUTING.md](CONTRIBUTING.md).

## Traducciones

Los textos de origen están en inglés. El dominio de texto es `trailseo-ai-visibility`; la plantilla `.pot` y la traducción al español de España están en `languages/`.

El español de España va incluido. En otros idiomas, WordPress carga los paquetes de [translate.wordpress.org](https://translate.wordpress.org/), que es también donde se aportan.

## Licencia

GPL-2.0-or-later. Ver [LICENSE](LICENSE).

---

Hecho por [TrailSEO](https://trailseo.com/). Es un plugin independiente construido sobre la API pública de Mencoro; no es un producto oficial de Mencoro. Mencoro es una marca de sus respectivos propietarios.
