# Esforzados Office Viewer

El visor de solo lectura de ArcadeCloud usa Shrimp Doc Viewer **0.5.0** con **@embedpdf/pdfium 2.15.1**. El corte de ArcadeCloud auditado fue `8b1a0a82671f1c0fcc12976a0c271a6ffd89b06a`, posterior a los PR #765–#768 de papelera y editor de texto. La publicación npm de Shrimp corresponde a `87e07ebfc2f021f9d7fc0e16494568754786ecb6`, del 14 de agosto de 2026. El archivo de bloqueo contiene versiones e integridades de los dos paquetes.

## Componentes y flujo

- `office-viewer/index.php` usa la sesión normal. El registro de formatos se define en `office-viewer/formats.json`. El selector de Mis datos consulta `NativeDriveService`, con carpetas, búsqueda y paginación del catálogo.
- `office-viewer/api.php` usa el identificador interno y `FileRecordRepository::requireByRef` con usuario y `Found=1`. Valida el bloqueo. `FileAccessService::downloadStream` revalida la clave, ejecuta HEAD y solicita un GET condicionado con ETag. PHP entrega octetos privados en trozos de 64 KiB y libera la sesión antes de transferir. El navegador verifica longitud, MIME del objeto y firma/contenido del formato antes de montar el motor.
- El navegador necesita el archivo completo para montarlo. El motor renderiza páginas y hojas según las capacidades de cada formato. No se usa Range para el montaje. La ruta de descarga explícita reutiliza la firma temporal de S3 existente. La vista previa usa streaming del mismo origen para funcionar con el CORS actual. Se evaluará GET prefirmado directo si el piloto muestra presión de ancho de banda o de PHP-FPM.
- `file-applications.js` registra el visor y le da prioridad en la apertura ordinaria. Clic en archivo, menú contextual, búsqueda, menú Inicio y Aplicaciones reutilizan el gestor de ventanas. Drive 3D provee el mismo registro a través de su contexto nativo. El enlace de Drive Clásico entra a `so.php` e inicia el visor allí. FastDrive sirve el mismo código en su nodo y origen cuando está disponible. El visor del nodo pequeño prescinde del escritorio remoto.
- Abrir con conserva el visor PDF, el visor de imágenes y los editores aplicables. Los editores de texto, imágenes y Office tienen acciones explícitas. Los formatos ajenos al registro siguen las asociaciones anteriores.
- El iframe llena la ventana y hereda las operaciones del gestor de ventanas. Dentro ofrece selección, propiedades, descarga, cierre, tema y pantalla completa. Muestra zoom, ajustes, hojas o navegación cuando el formato expone los controles. Las páginas se navegan a través de los marcadores que genera la versión fijada. El cierre cancela las peticiones, llama a `destroy()` y retira el iframe. El build completa la liberación de los objetos WASM de hojas y diapositivas en la ruta de destrucción del motor.

## Compatibilidad comprobada en Chromium

| Grupo | Formatos que renderizaron |
| --- | --- |
| Office | DOCX, XLSX, PPTX |
| OpenDocument | ODT, ODS, ODP |
| Documentos y texto | PDF, RTF, CSV, TSV, TXT, MD y MARKDOWN |
| Imágenes | PNG, JPG, JPEG, GIF, WEBP, BMP y SVG rasterizado por el navegador como imagen |

La versión comprobada reconoce PNG, JPEG, GIF, BMP, WebP y SVG en `sniffImage`. TIFF, AVIF, HEIC y los formatos binarios DOC, XLS y PPT quedan fuera del registro. Las imágenes animadas dependen del decodificador del navegador. El texto se acepta en UTF-8 y UTF-16 con BOM. Los PDF con contraseña muestran un error y permiten descargar el original autorizado. El visor no ofrece impresión ni búsqueda dentro del contenido. PPTX incluye navegación por diapositivas y ajuste automático de ancho. La fidelidad de gráficos, contenido insertado, animaciones, transiciones, tipografías comerciales y multimedia depende de la capacidad del motor y del archivo. La prueba fue de renderizado y navegación, sin cotejo exhaustivo celda por celda o página por página.

## Licencias y compilación

El código de Shrimp se distribuye a elección MIT o Apache-2.0. Se usa la opción MIT, compatible con GPLv3 del repositorio. Se conservan ambos textos y los avisos de dependencias Rust del paquete. La fuente Noto Sans TC se sirve desde el mismo nodo con SIL OFL 1.1 y su aviso original. Es una fuente de respaldo y las fuentes comerciales faltantes pueden alterar el diseño. EmbedPDF se distribuye bajo MIT y se conserva `LICENSE.pdfium` con el texto de PDFium y sus componentes. El tarball de Shrimp no trae un icono con licencia específica verificable. Se usa un icono propio de documento. No se incluyen los ejemplos del repositorio externo en los recursos de producción.

En un checkout limpio de la revisión, ejecutar con Node 22 o 24:

```bash
cd drive/office-viewer
npm ci --ignore-scripts
npm audit --omit=dev
npm run build
```

La compilación usa únicamente los dos paquetes bloqueados, copia los recursos de ejecución y aplica sustituciones verificadas para CSP de workers, localización y liberación de objetos XLSX/PPTX. El resultado es `dist/shrimp-0.5.0_pdfium-2.15.1` (~15 MiB expandidos). Se publica como un paquete estático separado para que un checkout por sí solo conserve las asociaciones anteriores. El build está previsto para un directorio de salida sin esa versión. La EC2 únicamente sirve los recursos, con MIME `application/wasm` para WASM y `text/javascript` o `application/javascript` para ESM. `worker.php` entrega el import de cada worker con CSP propia. No requiere servidor Node, compilador Rust o servicio documental. No se agregaron workflows.

Para actualizar, fijar versiones e integridades nuevas, revisar avisos y API, actualizar identificador de distribución y los parches del build y probar cada familia de formato. No reutilizar el directorio de una distribución anterior con bytes distintos.

## Seguridad y presupuestos

El visor y sus workers tienen CSP propia con WASM limitado a su superficie. La sesión y los accesos siguen las políticas de Drive. El iframe impide formularios y navegación superior mediante sandbox, y conserva el origen para autenticar y usar workers. Es un aislamiento de capacidades dentro del origen de Drive. Un origen dedicado con controles de sesión propios sería necesario para un aislamiento independiente de ejecución JavaScript. El uso de SVG se restringe a `img` y no se inserta su DOM. La prevalidación ZIP verifica directorio y encabezados, rechaza entradas repetidas, solapadas o cifradas y comprueba el tamaño real de expansión fuera del hilo principal. El servicio carece de operaciones de escritura sobre archivos. `npm audit --omit=dev` devolvió cero avisos para los paquetes npm durante la prueba. La cobertura del audit de npm no alcanza todos los binarios nativos incluidos.

| Variable PHP-FPM | Configuración inicial | Tope de configuración |
| --- | ---: | ---: |
| `ARCADECLOUD_OFFICE_VIEWER_MAX_BYTES` | 16 MiB | 32 MiB |
| `ARCADECLOUD_OFFICE_VIEWER_MAX_EXPANDED_BYTES` | 96 MiB | 128 MiB |
| `ARCADECLOUD_OFFICE_VIEWER_MAX_ENTRIES` | 2,048 | 4,096 |
| `ARCADECLOUD_OFFICE_VIEWER_MAX_PIXELS` | 25,165,824 | 41,943,040 |
| `ARCADECLOUD_OFFICE_VIEWER_TIMEOUT_MS` | 30,000 | 120,000 |
| `ARCADECLOUD_OFFICE_VIEWER_MAX_WINDOWS` | 4 por escritorio | 6 |

En navegadores que informan hasta 2 GiB por `navigator.deviceMemory`, el escritorio admite hasta dos visores. El presupuesto de píxeles se comprueba una vez que el navegador obtiene las dimensiones, por lo que no limita la primera fase de decodificación por sí solo. Los tamaños y tiempos son valores iniciales conservadores para el piloto. El tiempo de carga cancela transferencia e inspección ZIP. Para una operación síncrona del motor o una inicialización que ya corre dentro del iframe, la liberación completa depende de que el navegador recupere el control y cierre ese contexto. XLSX y PPTX incluyen trabajo en el hilo del visor. Los estimados no son cuotas de heap o de CPU. Falta comprobar concurrencia y tamaños de frontera en Android físico.

## Pruebas

- PHP 8.4.28 y Node 24. Pasaron lint de PHP, pruebas del registro con y sin el visor, y pruebas del preflight ZIP.
- Chromium 143, con escritorio, gestor de ventanas e iframe reales y un servicio de archivos local simulado. Pasaron los formatos de la tabla, navegación DOCX y PPTX, control de hojas XLSX, zoom, selector, propiedades, maximizar, minimizar, reabrir y cerrar. Se incluyeron un SVG con una referencia remota, un contenedor dañado, contenido de tipo incoherente y un PDF cifrado. La captura de red no registró solicitudes HTTP a terceros durante la vista previa. Los estados 404, 413 y 423 se probaron con respuestas simuladas.
- La captura móvil corresponde a Chromium con perfil Pixel 7 emulado. La disponibilidad, el gesto táctil, la presión de memoria y el rendimiento quedan pendientes en un teléfono Android real.
- Heap JavaScript tras GC, en bytes medidos por Chromium CDP. Cada documento se midió en una sesión independiente. La métrica excluye memoria de workers, WASM lineal, buffers de gráficos, CPU y RSS de EC2.

| Documento | Escritorio antes | Abierto | Tras cerrar |
| --- | ---: | ---: | ---: |
| DOCX sintético | 666,464 | 2,323,036 | 1,687,504 |
| XLSX de muestra | 666,464 | 2,347,252 | 1,662,880 |
| PPTX de muestra | 666,464 | 2,355,268 | 1,670,416 |
| PDF sintético | 666,464 | 2,121,208 | 1,589,904 |

Antes de producción quedan pendientes las mediciones de EC2 pequeña y PHP-FPM bajo carga, el pilotaje con dos identidades en un prefijo autorizado, confirmar versión y metadatos S3 antes y después de la lectura, MIME de Nginx, FastDrive y Drive 3D con catálogo real, y las pruebas móviles físicas. La muestra XLSX verificó que cambia de hoja y que dibuja un canvas. La verificación detallada de gráficos de Office y las pruebas de pantalla completa y concurrencia en un móvil real siguen pendientes.

## Actualización y reversión

Los workflows de despliegue y GitOps de AWS revisados se activan al modificar sus propias solicitudes versionadas o ejecutarlos manualmente. Este cambio no aborda esas rutas. Aun así, el PR debe aprobarse y fusionarse antes de cualquier instalación. En ambos nodos, previa autorización, usar el propietario del checkout `/var/www/arcadecloud-drive` y una copia local verificada del paquete de recursos. Actualizar la EC2 grande cuando se encuentre operativa y se autorice su actualización.

```bash
cd /var/www/arcadecloud-drive
OFFICE_RELEASE_SHA='<sha-de-fusion-verificado>'
git fetch origin main
git switch main
test -z "$(git status --porcelain -uno)" &&
git merge-base --is-ancestor "$OFFICE_RELEASE_SHA" origin/main &&
git merge --ff-only "$OFFICE_RELEASE_SHA" &&
php -l drive/office-viewer/index.php &&
php -l drive/office-viewer/api.php &&
php -l drive/office-viewer/worker.php
```

Tras comprobar ese bloque, instalar el paquete verificado en el mismo filesystem con movimiento final atómico:

```bash
cd /var/www/arcadecloud-drive
OFFICE_ASSET_DIR='drive/office-viewer/dist'
OFFICE_ASSET_VERSION='shrimp-0.5.0_pdfium-2.15.1'
OFFICE_ARCHIVE='/tmp/esforzados-office-viewer-shrimp-0.5.0.tar.gz'
mkdir -p "$OFFICE_ASSET_DIR"
OFFICE_STAGING="$(mktemp -d "$OFFICE_ASSET_DIR/.install.XXXXXX")"
tar -xzf "$OFFICE_ARCHIVE" -C "$OFFICE_STAGING" &&
test -f "$OFFICE_STAGING/$OFFICE_ASSET_VERSION/release.txt" &&
test ! -e "$OFFICE_ASSET_DIR/$OFFICE_ASSET_VERSION" &&
mv "$OFFICE_STAGING/$OFFICE_ASSET_VERSION" "$OFFICE_ASSET_DIR/" &&
rmdir "$OFFICE_STAGING"
```

Para comprobar WASM y ESM, usar las rutas `/office-viewer/dist/shrimp-0.5.0_pdfium-2.15.1/shrimp/wasm/dv_wasm_bg.wasm` y `/office-viewer/dist/shrimp-0.5.0_pdfium-2.15.1/shrimp/src/index.js` en el dominio de cada nodo. Si el root publicado difiere, usar la URL que entrega el escritorio. Renombrar `release.txt` a `release.disabled` dentro de la distribución retira la asociación y deshabilita nuevas aperturas al recargar el escritorio. Para revertir código, usar un PR con `git revert` de la fusión y un avance rápido al commit de reversión validado.
