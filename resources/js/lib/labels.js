/**
 * Printable labels with Code 128 barcodes, so bins and packages can be scanned instead of typed.
 * The barcode library is loaded the first time a label is printed.
 */

/** Names typed by users go into the label's HTML, so they are escaped. */
export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
}

/** An SVG barcode for `text`, as markup to place in a label. */
export async function barcodeSvg(text, { height = 56 } = {}) {
    const { default: JsBarcode } = await import('jsbarcode');
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    JsBarcode(svg, String(text), { format: 'CODE128', height, margin: 0, displayValue: false });

    return svg.outerHTML;
}

/**
 * Open the print dialog for a sheet of labels.
 *
 * Call it straight from a click: the window opens before anything is awaited, so browsers do
 * not block it as a pop-up, and the labels are written in once their barcodes are drawn.
 *
 * @param {string} title  window title
 * @param {() => Promise<string[]>} buildLabels  inner HTML of each label
 * @param {{ width: string, height: string }} size  label size, e.g. { width: '70mm', height: '35mm' }
 * @returns {Promise<boolean>} false when the browser blocked the window
 */
export async function printLabels(title, buildLabels, size) {
    const sheet = window.open('', '_blank', 'width=640,height=520');
    if (!sheet) {
        return false;
    }

    const labels = await buildLabels();
    sheet.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${escapeHtml(title)}</title><style>
        @page { margin: 8mm; }
        body { font-family: system-ui, sans-serif; margin: 0; color: #000; }
        .sheet { display: flex; flex-wrap: wrap; gap: 4mm; }
        .label { width: ${size.width}; height: ${size.height}; box-sizing: border-box; padding: 3mm; border: 0.3mm dashed #999;
                 display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; overflow: hidden; break-inside: avoid; }
        .label svg { width: 100%; height: auto; max-height: 60%; }
        .code { font-size: 20pt; font-weight: 700; letter-spacing: 1px; margin: 1mm 0; }
        .small { font-size: 9pt; margin: 0.5mm 0; }
        @media print { .label { border-color: transparent; } }
    </style></head><body><div class="sheet">${labels.map((label) => `<div class="label">${label}</div>`).join('')}</div></body></html>`);
    sheet.document.close();
    sheet.focus();
    sheet.print();

    return true;
}

/**
 * Open the print dialog for an A4 document such as a pick list or delivery receipt.
 * Like printLabels, call it straight from a click.
 *
 * @param {string} title  window title
 * @param {() => Promise<string>} buildBody  inner HTML of the page
 * @returns {Promise<boolean>} false when the browser blocked the window
 */
export async function printDocument(title, buildBody) {
    const sheet = window.open('', '_blank', 'width=820,height=900');
    if (!sheet) {
        return false;
    }

    const body = await buildBody();
    sheet.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${escapeHtml(title)}</title><style>
        @page { size: A4; margin: 12mm; }
        body { font-family: system-ui, sans-serif; font-size: 10pt; color: #000; margin: 0; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 8mm; border-bottom: 0.5mm solid #000; padding-bottom: 3mm; margin-bottom: 4mm; }
        .head h1 { font-size: 16pt; margin: 0 0 1mm; }
        .head .company { font-size: 11pt; font-weight: 600; }
        .head .doc { text-align: right; }
        @media screen { body { padding: 12mm; max-width: 186mm; } }
        .head .doc svg { height: 12mm; width: auto; max-width: 70mm; display: block; margin-left: auto; }
        .head .no { font-size: 13pt; font-weight: 700; letter-spacing: 0.5px; }
        .facts { display: grid; grid-template-columns: 1fr 1fr; gap: 2mm 8mm; margin-bottom: 4mm; }
        .facts .label { font-size: 8pt; text-transform: uppercase; color: #444; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 0.2mm solid #888; padding: 1.5mm 2mm; text-align: left; vertical-align: top; }
        th { background: #eee; font-size: 8.5pt; }
        td.num, th.num { text-align: right; white-space: nowrap; }
        td.tick { width: 14mm; text-align: center; }
        .mono { font-family: ui-monospace, monospace; white-space: nowrap; }
        tr { break-inside: avoid; }
        .note { margin-top: 3mm; font-size: 9pt; }
        .signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10mm; margin-top: 14mm; }
        .signs div { border-top: 0.3mm solid #000; padding-top: 1mm; font-size: 8.5pt; }
        .signs strong { display: block; font-size: 9.5pt; }
        .printed { margin-top: 6mm; font-size: 7.5pt; color: #555; }
    </style></head><body>${body}</body></html>`);
    sheet.document.close();
    sheet.focus();
    sheet.print();

    return true;
}
