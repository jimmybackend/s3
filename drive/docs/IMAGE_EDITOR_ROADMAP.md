# ArcadeCloud Image Editor — roadmap

## Phase 00 — baseline and inventory
Baseline main: 115778127c7bbdadd5c3674f8a2cd923b0494624. Existing viewer: drive/js/file-applications.js; image-rotate.php delegates to ImageRotationController. Rotation supports JPEG, PNG, WebP, -90/90/180 degrees, authentication and CSRF, ownership/locked-file checks via FileRecordLocator and thumbnail invalidation. It reads the object before checking 25 MiB, replaces it without a conditional version check and does not directly update FileS3.Tamano. Preview is not the original. Reuse FileAccessService, GeneratedFileRepository and existing upload/storage policies after review.

Node Drive sample supplied by operator, 2026-12-16 08:05 local: t3.small, 2 vCPU, 1.86 GB RAM, 41.6% used, 1.09 GB available, PHP 8.5.12, 14.14 GB free disk. Historical RAM max 46.8%; not a load test. FastDrive runtime unmeasured. AWS bridge only permits status, not remote commands.

Mi nodo exposes image_capabilities to superadmin only: current PHP SAPI Imagick registered formats and GD reported flags, APCu cache 300 seconds where available. No external processes, file decoding, S3 calls, AWS calls or container checks added. Registered does not prove reading/writing or policy/delegate availability. CLI binaries, native libraries and actual codec round trips remain to be inventoried; missing data must not be interpreted as absence. No production deployment or installation authorized by this document.

## Phases
00 Audit, runtime inventory and documentation; close after collecting live evidence.
01 Modular iframe, preserve existing viewer, same-origin first; cross-origin allowlist and scoped authorization before wider integration.
02 Extensible format registry, actual MIME detection and explicit read/write capability.
03 Canvas layers, original resolution, alpha, EXIF orientation, zoom and pan.
04 Rotation, mirrors, crop and resize.
05 Pencil, eraser, highlighter, color, thickness, pointer input.
06 Text, arrows and shapes.
07 Photo adjustments.
08 Undo/redo, restore and independent annotations.
09 Special formats: animated/multipage, vector, RAW and layered documents; no silent flattening.
10 Save copy by default; explicit overwrite with version check, backup/recovery, metadata and thumbnail consistency.
11 Integrate OS, Drive 3D, FastDrive and authorized Esforzados applications.
12 Browser-first, memory budgets, workers, heavy conversions only with availability and authorization.
13 Security, MIME validation, CSRF, SVG isolation, pixel limits, permissions and recovery.
14 Format fixtures, mobile/desktop, concurrency, integrity and regression tests.
15 Documentation, validation and merge; deployment separate.

Target formats: JPEG, PNG, WebP, BMP, GIF, TIFF, ICO, SVG, AVIF, HEIC/HEIF, JP2, JXL, APNG, TGA, PSD, RAW/DNG/CR2/CR3/NEF/ARW, PCX, PPM/PGM/PBM. No universal support claimed. Preserve resolution, alpha, profiles and metadata where possible; explicitly disclose losses. No new database tables unless justified. Initial proposed server pilot limits (not measured): one conversion, 25 MiB compressed, 12 MP, worker memory budget 128 MiB subject to actual codec tests; no heavy synchronous FPM processing or automatic FastDrive wake.

## Phase 01 implementation
Same-origin read-only shell at drive/image-editor/index.php; source.php uses FileAccessService::downloadStream with 25 MiB compressed cap, ownership and lock checks, and a fixed raster MIME allowlist. MIME here is stored metadata, not actual content detection (phase 02). The old viewer stays default; Open with and viewer toolbar expose the editor. State messages v1 are limited to ready/error, exact origin and iframe WindowProxy, and listener cleanup. No credentials or write operations in messages. The iframe has same-origin and script access for the trusted local application; CSP restricts resources and embedding. Cross-origin callers require a separate authorization contract and explicit origin allowlist, not enabled. Browser decoding limits and pixel budgets still require validation. No SVG or special format conversion, no save, no automatic FastDrive wake. Phase 00 live inventory remains pending. No deployment performed.

## Phase 02 implementation
Central ImageFormatRegistry catalogs 25 target formats and supplies IDs to the local runtime inventory. Six browser raster candidates use a bounded 4096-byte signature probe on the authorized original stream, rejecting unsupported signatures and conflicting declared MIME (generic binary metadata accepted). The inspected prefix is replayed without seeking or downloading the object twice. Header signatures are not full decoding, malware detection or proof of integrity; animated PNG/WebP/GIF, AVIF variants, dimensions and decompression budgets require later validation. Specialized formats remain catalog-only, not enabled for viewing, editing or export. Actual codec round trips and native library inventory remain pending. No production deployment.

## Phase 03 implementation
Browser Canvas engine with separate source and transparent annotation buffers at decoded natural dimensions; zoom uses CSS sizing and does not resample backing buffers. Scroll/pointer panning, fit and 100% controls, source image release after draw, buffer release on non-persisted pagehide. Initial client admission: 12 million pixels, 8192 px per side, two RGBA buffers ~91.6 MiB maximum, excluding browser decode, GPU and other overhead. Checks run after browser image decoding but before allocating full-sized canvases, not a pre-decode bomb defense. Browser orientation and color handling apply; no EXIF/ICC preservation or exact encoded pixel dimensions guaranteed. Animated files show a single frame only, no export or overwrite. Annotation context and coordinate mapping are foundations, not drawing tools. Fake Canvas tests verify dimensions, mapping, isolation and release; real browser/mobile rendering and memory pressure remain to validate. No AWS changes or production deployment.

## Phase 04 implementation
Local raster rotation ±90° and arbitrary finite angle (expanded transparent bounds), horizontal/vertical mirror, numeric crop and explicit resize. Identical transforms on base and annotation buffers; crop coordinates refer to current pixels. Temporary output pair and input pair budget 192 MiB estimated RGBA, excluding GPU/decoder overhead. Operations are destructive to the local working buffers; no undo until phase 08. No file writes. Geometry controls collapse on mobile. Tests use fake Canvas and verify dimensions and bounds, not real pixel fidelity. Browser rendering and allocation failure behavior require further validation.

## Phase 05 implementation
Annotation-only pencil, eraser (destination-out), marker (source-over with opacity capped at 35%), RGB color, brush width 1–200 image pixels and opacity 1–100%. Marker segments can accumulate opacity at overlaps; uniform per-stroke compositing remains a refinement. Pointer capture supports mouse, touch and pen through a single active pointer; pan and drawing are mutually exclusive. Pressure sensitivity and real device/browser tests are pending. No additional full-size buffers allocated for drawing, no history or persistence. Mock tests verify compositing modes, input bounds and opacity, not pixel fidelity. Geometry is blocked during an active drawing pointer. No AWS or production changes.

## Phase 06 implementation
Single editable draft for line, arrow, rectangle, square, ellipse, circle and text. Numeric position and dimensions, stroke/fill, opacity and font controls, bounded miniature preview, explicit raster commit to annotation layer, cancel before commit. Draft invalidated by geometry and form edits. Committed figures are raster pixels, not individually selectable or movable afterward; vector object history and direct pointer positioning remain pending. Lines/arrows currently run from upper left to lower right of their bounding rectangle. Text is clipped to its bounding box and uses browser fonts. No additional full-resolution buffer or persistence. Mock regression covers validation and commit, not browser pixel fidelity. No production changes.

## Phase 07 implementation
Base-only local brightness, contrast, saturation, approximate RGB warmth, grayscale, sepia, inversion, five-point sharpening and blur. Numeric controls and bounded 480x320 preview with unchanged annotation overlay; explicit apply and reset of pending settings. Applied effects are cumulative raster edits, not reversible until phase 08. Alpha channel unchanged. Full-size processing estimated 16 bytes/pixel or 20 with spatial kernel including existing layers; 192 MiB admission limit, excluding GPU/runtime overhead. Spatial effects on large images may block UI; worker optimization remains pending. Preview spatial effect scale is approximate. Regression tests verify selected pixel calculations, alpha and admission, not real browser performance. No persistence, AWS changes or deployment.

## Phase 08 implementation
Local undo/redo snapshots of affected raster layers: both for geometry, base for photo edits, annotations for strokes, figures and clearing. One snapshot per stroke, redo invalidation after committed edit, at most 20 past entries and 192 MiB estimated snapshot data across history stacks and pending snapshot. Old entries evicted under pressure. This history budget is separate from working Canvas and photo/geometry temporary buffers; aggregate peak memory can exceed 192 MiB and still needs device testing and optimization. Undo/redo can refuse an operation if inverse and target cannot fit. Annotation visibility is presentation-only; hidden annotations remain in the buffer. Restore original reloads the authorized source after confirmation, discards history and may retrieve a newer S3 version if externally changed. No individual vector object selection, durable recovery, export or writes. Tests use simulated Canvas contexts. No deployment.

## Phase 09 — conservative container policy (partial)
Bounded PNG chunk-prefix and WebP VP8X animation detection, conservative GIF/AVIF possible multi-frame classification and explicit unknown state. Header hints do not establish full-file integrity or static content. APNG MIME alias accepted for PNG signature; all browser previews remain single-frame Canvas snapshots with explicit warning. Source response includes X-ArcadeCloud-Image-Kind for future consumers; existing img-based UI does not read this header. Registry routes specialized formats to isolated worker candidates only; no verified codec, conversion execution, SVG rendering, multipage editing, PSD layers or RAW decoding enabled. No automatic EC2 startup. Overwrite is always prohibited by this policy; future save must enforce preservation and verified full-file checks. Mock header fixtures test classification, not actual codec round trips. Phase 00 live inventory remains required to finish specialized conversion. No deployment or source writes.
