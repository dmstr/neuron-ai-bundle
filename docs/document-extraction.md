<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Document extraction and chunking

[Documentation index](README.md) · [Package README](../README.md)

`Dmstr\NeuronAiBundle\Document` turns uploaded files into chunks ready for embedding. It is kernel-free library code: it reads a local file and returns value objects, and knows nothing about storage, entities or jobs. Storing files, persisting chunks and embedding them is the application's job.

```php
$mimeType = $typeDetector->detect($localPath, $originalFilename);
$extracted = $extractorRegistry->extract($mimeType, $localPath, new ExtractionOptions($originalFilename));
if ($extracted->isEmpty()) {
    // no text content
}
$chunks = $markdownChunker->chunk($extracted, ChunkOptions::fromArray($payload, $defaults));
// $extracted->extractorName, e.g. "text" or "pdf"; $extracted->pageCount for PDFs; each Chunk has breadcrumb, body, index
```

Services (private, autowirable by class name): `Document\TypeDetector`, `Document\Extractor\ExtractorRegistry`, `Document\Extractor\TextExtractor`, `Document\Extractor\PdfExtractor`, `Document\Extractor\SpreadsheetExtractor` and `Document\Chunker\MarkdownChunker`.

## Type detection

`TypeDetector::detect(string $path, ?string $filename = null): string` returns a MIME type from the file content (finfo via `league/mime-type-detection`). The extension only refines within the text family: text with a filename ending in `.md` or `.markdown` is `text/markdown`, other text is `text/plain`. A non-text signature is returned as detected, so PNG bytes in a `.md` file stay `image/png` and are rejected as unsupported; an extension never makes binary content look like text. An empty file counts as text and ends up as an empty extraction. Undetectable content is `application/octet-stream`. Spreadsheets get a second narrow refinement, because libmagic recognises OOXML and ODF files only when their ZIP entries come in a particular order (Alpine's libmagic reports an ods written by phpspreadsheet as `application/zip`): a ZIP or undetectable signature with the extension `.xlsx` or `.ods`, and an OLE2 or undetectable signature with `.xls`, become the spreadsheet type of the extension. No other signature is refined, so a PDF, an image or text never becomes a spreadsheet by its name. Pass the original filename, because the file handed over is usually a temporary copy without an extension.

## Extractors

An extractor implements `Document\Extractor\ExtractorInterface`:

```php
public function name(): string;                       // short, stable, e.g. "text"
public function supports(string $mimeType): bool;     // lower case, no parameters
public function extract(string $path, ExtractionOptions $options): ExtractedDocument;
```

`extract()` returns an `ExtractedDocument`: an ordered list of `Section` objects (`text`, plus the 1-based `page` of a PDF page or the `sheet` name of a spreadsheet sheet), `pageCount` (pages of a PDF including those without text, null for other formats), `isEmpty()` and `text()` (sections joined by a blank line). A file without text yields a document without sections; a file that cannot be read or decoded throws `ExtractionException`, whose message is meant for end users.

`ExtractorRegistry` collects all services tagged `dmstr_neuron_ai.document_extractor`. `find(string $mimeType): ?ExtractorInterface` returns the first extractor that supports the type, `extract(string $mimeType, string $path, ExtractionOptions $options)` runs it and sets its `name()` as `extractorName` on the result, and an unsupported type throws `UnsupportedDocumentException` (an `ExtractionException`) with the message `unsupported file type <mime>`. MIME types are lower-cased and stripped of parameters such as `; charset=utf-8` before matching.

The bundle ships three extractors:

| Extractor (`name()`) | MIME types | Output |
| --- | --- | --- |
| `TextExtractor` (`text`) | `text/markdown`, `text/x-markdown`, `text/plain` | the whole text as one section, a YAML frontmatter block of a Markdown file returned apart |
| `PdfExtractor` (`pdf`) | `application/pdf` | one section per page with text, `page` set; `pageCount` |
| `SpreadsheetExtractor` (`spreadsheet`) | `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` (xlsx), `application/vnd.ms-excel` (xls), `application/vnd.oasis.opendocument.spreadsheet` (ods) | one section per sheet with content, `sheet` set |

`TextExtractor` strips a UTF-8 byte order mark, rejects invalid UTF-8 and NUL bytes, normalises CRLF and CR to LF and returns the whole text as one section; heading structure is left to the chunker.

**Frontmatter.** In a Markdown file (original filename `.md` or `.markdown`, `TypeDetector::isMarkdown()`) a leading block between `---` on the first line and a closing `---` or `...` line that parses as a YAML mapping is cut from the text and returned as `ExtractedDocument::$frontmatter` (JSON-safe: dates as ISO 8601 strings), so it is neither chunked nor embedded. Anything else stays text: a horizontal rule followed by prose, invalid YAML, a list or a scalar, or a block that does not start on the first line. Plain text keeps the block: a `.yaml`, `.txt` or `.csv` file may start with `---` (a multi-document YAML file does). The stored file is not touched, so the document hash still covers the block and a change to it alone is detected. The application records the block in the document metadata (`metadata.frontmatter`, its `title` as `topic` and `title`) and on the embeddings (`frontmatter`, filterable with `{"frontmatter": {"tags": ["…"]}}`).

`PdfExtractor` reads text PDFs with `smalot/pdfparser` (pure PHP, no OCR). Pages without text are dropped but counted in `pageCount`. Page text is cleaned for storage (NUL bytes removed, invalid UTF-8 replaced, LF line endings). It throws a readable `ExtractionException` for an encrypted or password-protected file, a damaged or truncated file, a file above the page limit, and a PDF without any text (scanned or image-only, which would need OCR); the last case throws instead of returning an empty document, so the user learns why.

`SpreadsheetExtractor` reads xlsx, xls and ods with `phpoffice/phpspreadsheet`; only these three readers are tried, so CSV or HTML content is never parsed as a spreadsheet (CSV stays `text/plain` for `TextExtractor`). The reader runs read-only (`setReadDataOnly(true)`, `setReadEmptyCells(false)`): no styles or number formats, so dates appear as serial numbers. A formula cell contributes the cached value stored by the application that saved the file, empty when none was stored; the calculation engine never runs and the formula text is never used. Each sheet's text is a heading with the sheet name followed by a Markdown table whose header is the sheet's first non-empty row; empty rows and columns are dropped, line breaks inside a cell become spaces and `|` is escaped:

```markdown
# Products

| Name | Price | Notes |
| --- | --- | --- |
| Widget | 9.5 | blue \| small |
```

The chunker thus uses the sheet name as breadcrumb and repeats the header row at the top of every chunk of a large sheet. Sheets without content are skipped; a workbook without content yields an empty document. A file that is not a readable workbook, or one above the cell limit, throws a readable `ExtractionException`.

### Limits and large files

A PHP memory fatal cannot be caught: it ends the worker (for example one started with `--memory-limit=512M`), leaves the job `running` and the document `extracting`, and the transport delivers the message again. The extractors therefore check their limits before the expensive step and fail the document with a readable message instead:

| Limit | Default | Where |
| --- | --- | --- |
| PDF pages | 500 (`PdfExtractor::DEFAULT_MAX_PAGES`) | checked after parsing, before any page text is extracted |
| PDF decompressed stream | 16 MiB per stream (`PdfExtractor::DEFAULT_DECODE_MEMORY_LIMIT`, pdfparser `setDecodeMemoryLimit()`) | while parsing; image streams are not kept (`setRetainImageContent(false)`) |
| Spreadsheet cells | 100,000 (`SpreadsheetExtractor::DEFAULT_MAX_CELLS`), rows x columns of the used range summed over all sheets | from `listWorksheetInfo()` before the workbook is loaded, again per loaded sheet |

A workbook of 5,000 rows x 20 columns (100,000 cells, about 600 KB as xlsx) peaks at about 65 MB during extraction. The limits are constructor arguments; an application that needs other values overrides the service definition, e.g. `Dmstr\NeuronAiBundle\Document\Extractor\PdfExtractor: { arguments: { $maxPages: 200 }, tags: [dmstr_neuron_ai.document_extractor] }`.

Guideline for large files: pdfparser still loads and parses the whole PDF in memory, which takes a multiple of the file size and more for PDFs with many fonts and pages, so keep PDFs well below 20 MB and split long manuals into parts of a few hundred pages. Split workbooks above the cell limit by sheet or remove unused rows and columns: a single cell far below the data counts the whole rectangle up to it. Export scanned PDFs through OCR first, because the extractor reads only embedded text. Keep the application's upload limit (for example 20 MB) in line with the worker's memory limit.

An application adds an extractor by tagging its service; the tag must be explicit, because autoconfiguration does not add it. A higher `priority` puts it in front of the built-in extractor:

```yaml
services:
    Acme\Document\CsvExtractor:
        tags:
            - { name: dmstr_neuron_ai.document_extractor, priority: 10 }
```

## Chunker

`MarkdownChunker::chunk(ExtractedDocument|string $text, ChunkOptions $options): list<Chunk>` splits Markdown and plain text. A `Chunk` has `breadcrumb` (heading path such as `Guide > Setup > Docker`, empty when none), `body` and `index` (0-based, contiguous); `text()` is breadcrumb, blank line and body, `size()` its length in characters.

`ChunkOptions` holds three sizes in characters: `targetSize` (default 1500, maximum chunk body), `overlap` (200) and `minSize` (300). `targetSize` and `minSize` must be positive, `overlap` must not be negative (0 means no overlap) and must be smaller than `targetSize` and `minSize` must not exceed it; otherwise the constructor throws `InvalidArgumentException`. `ChunkOptions::fromArray(array $options, ?ChunkOptions $defaults = null)` reads the API keys `chunkTargetSize`, `chunkOverlap` and `chunkMinSize` (integers or digit strings from form fields) and falls back to `$defaults` for missing keys.

Rules:

1. Line endings become LF and noise runs collapse before chunking: three or more of the same character among `.`, `-`, `_`, `=` and `*` become exactly three (`Chunker\Noise::normalize()`), so dot leaders and rulers do not bloat chunks while table separator rows and thematic breaks stay valid.
2. The text is split into sections at ATX headings `#`, `##` and `###`; deeper levels, setext headings and lines inside fenced code blocks are body text. The heading line stays in its section's body, and the breadcrumb is the heading path.
3. A section consisting only of its heading line is merged into the following section. A section below `minSize` is merged into its neighbour as long as the result stays within `targetSize`; the merged section keeps the more specific breadcrumb.
4. A section above `targetSize` is split by separators in this order: fenced code block and table boundaries, blank line, line, sentence end. Pieces are packed up to `targetSize`, and up to `overlap` characters of a full chunk's end are repeated at the start of the next one.
5. A table larger than `targetSize` is split between rows; a row is never split, and the header and separator rows are repeated at the top of every continuation chunk. Table chunks carry no overlap.
6. As a last resort, a single line without separators (or a single table row) longer than `targetSize` is cut hard, so no chunk body exceeds `targetSize` characters. The size is counted in characters, not tokens: keep the embedding handler's own length guard as the last line of defence against the model's context window.
7. Exact duplicate bodies within one document are dropped, the first occurrence wins, and the indexes are renumbered.

Blank input yields no chunks. A document of heading lines only yields a chunk whose body is the heading lines. An `ExtractedDocument` is chunked as the text of all its sections; page and sheet provenance is not mapped onto chunks yet, but a sheet's name reaches its chunks as the breadcrumb through the sheet heading.

See also: [knowledge-base.md](knowledge-base.md), [test-seams.md](test-seams.md)
