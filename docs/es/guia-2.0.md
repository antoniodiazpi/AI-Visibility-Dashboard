# Guía de la versión 2.0

## Instalar

Plugins → Añadir nuevo → Subir plugin, elige `trailseo-ai-visibility-2.0.0.zip` y actívalo. Necesita WordPress 6.5 y PHP 7.4 o posteriores.

## Actualizar desde la 1.0.2

1. Haz una copia de los archivos y de la base de datos.
2. Sube el ZIP nuevo y acepta reemplazar el plugin. No lo borres antes: borrarlo elimina los ajustes.
3. Listo. Se conservan la clave, el proyecto, los motores, el periodo, quién ve el widget y las últimas cifras. No hace falta reactivar.

La opción «Quién ve el widget» está ahora en Ajustes → Visibilidad en IA → General.

**Volver atrás:** sustituye la carpeta del plugin por la de la 1.0.2 y, si hiciera falta, restaura la copia de la base de datos. No uses «Borrar» para volver atrás.

## Empezar sin cuenta

1. En el Escritorio, o en **TrailSEO AI** en el menú lateral, pulsa **Analizar mis contenidos**.
2. Mira los tres contenidos de la semana. Puedes editar, preparar un guion, aplazar 7 días o marcar como revisado.
3. En **Oportunidades** tienes la lista completa, con filtros por tipo, oportunidad y estado.
4. En **Reutilizar** eliges formato, público, objetivo y tono, editas el texto y lo copias o lo descargas.

En Ajustes → General eliges qué tipos de contenido se analizan y si se muestra la columna «Revisión editorial».

## El panel

**TrailSEO AI** tiene su propia entrada en el menú lateral, con Resumen, Oportunidades, IA de Google, Reutilizar, Ayuda y Ajustes. En Resumen y en Ayuda hay enlaces a TrailSEO, a Mencoro y a la guía para hacer vídeos con Vuela AI. No cargan nada ni llevan códigos de seguimiento.

## Visible en la IA de Google, sin clics (desde la 2.1.0)

La pestaña **IA de Google** dice qué páginas enseña Google en los resúmenes de IA y en el Modo IA sin que nadie las abra, y qué añadir a cada una.

1. En Search Console, abre el informe de IA generativa y elige los últimos 3 meses.
2. Pulsa **Exportar** y descárgalo en Excel o CSV.
3. Súbelo en **TrailSEO AI → IA de Google**. Solo pueden hacerlo los administradores.

- La lista va de más a menos impresiones. Las direcciones de un mismo contenido con distintos parámetros se suman.
- La sugerencia sale de reglas fijas: **plantilla** si hay tres pasos numerados o más, **calculadora** si el texto da porcentajes o importes, y **ejemplo propio** en los demás casos. Si además hay tres apartados o pasos y ningún vídeo, propone preparar un guion.
- Por debajo de 300 impresiones avisa de que hay pocos datos. Con 300 impresiones y ningún clic, el porcentaje real de clics aún podría llegar al 1 %.
- El archivo no se conserva y no se conecta con Google. Cada importación sustituye a la anterior, y puedes borrar los datos.
- Las tres prioridades de la semana no cambian: no usan estas cifras.

## Del guion al vídeo

Debajo de los guiones de vídeo tienes el siguiente paso: completar los huecos, pulsar **Copiar solo la voz** y grabarla o pegarla en una herramienta de vídeo. El enlace abre una guía en trailseo.com que lo explica con Vuela AI. Esa guía tiene enlaces de afiliado, y el plugin lo avisa.

## Conexión opcional

- **Mencoro:** Ajustes → Visibilidad en IA → Mencoro. Pega la clave, guarda y elige el proyecto. Detalles en [Primeros pasos](primeros-pasos.md).
- **Vuela AI, directo:** el complemento `trailseo-ai-visibility-vuela-1.0.0.zip` cambia la guía por el enlace de afiliado directo, con su aviso. No hace falta y se distribuye fuera de WordPress.org. Se activa en Ajustes → Integraciones.

## Permisos

| Quién | Qué puede hacer |
|---|---|
| Administradores | Todo: ajustes, clave, integraciones y analizar el sitio. |
| Editores, si lo permites en General | Ver el resumen y trabajar con el contenido que pueden editar. Ni ajustes ni clave, ni iniciar el análisis del sitio. |
| Demás usuarios | Nada, salvo que cambies el permiso con el filtro `aivd_widget_capability`. Aun así, solo ven lo que pueden editar. |

## Si algo no va

| Qué pasa | Qué hacer |
|---|---|
| El archivo de Search Console es «de otro informe» | Exporta el de IA generativa, sin comparar periodos. El de resultados de búsqueda no sirve. |
| «El archivo es de…» otra web | Es de otro dominio. En una copia de pruebas, acepta el público con el filtro `aivd_gsc_hosts`. |
| El análisis se para | Pulsa **Continuar**. Avanza solo mientras la pantalla está abierta y sigue donde se quedó. |
| «Ya se está analizando un lote» | Hay otra pestaña o persona analizando. Espera un minuto como mucho. |
| «No verificable» | Esa parte sale de un shortcode o de un bloque dinámico. El plugin no los ejecuta. |
| «No ha podido crear sus tablas» | El usuario de la base de datos necesita permiso para crear tablas. Pídelo a tu alojamiento. |
| Un contenido no aparece | Tiene que estar publicado, ser público, no tener contraseña y ser de un tipo elegido en General. |
| Problemas con Mencoro | [Solución de problemas](solucion-de-problemas.md). El análisis local sigue funcionando. |
