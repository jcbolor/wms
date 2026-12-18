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
