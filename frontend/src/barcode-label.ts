import JsBarcode from "jsbarcode";

export type BarcodeDetails = {
  barcode_id: number | null; article_barcode_id?: number; article_colour_barcode_id?: number; variant_label_barcode_id?: number; label_kind?: string; value: string; article_number: string; name: string; size: string; colour: string;
  category: string; audience?: string; selling_price?: number | string | null; active?: boolean; article_status?: string; stock_quantity?: number;
  available_sizes?: string[]; available_colours?: string[]; available_groups?: string[];
  available_variants?: {size:string;colour:string}[];
  stock_balances?: {scope:string;size:string|null;colour:string|null;quantity:number}[]; stock_note?: string;
};
export type LabelSettings = { width: number; height: number; show_price: boolean };
export type LabelItem = { quantity: number; snapshot: BarcodeDetails };

/** Render at 305 dpi with a fixed three-dot module; never squeeze bars to fit. */
export function labelCanvas(product: BarcodeDetails, settings: LabelSettings): HTMLCanvasElement {
  const { width, height } = settings;
  if (!Number.isFinite(width) || width < 30 || width > 210 || !Number.isFinite(height) || height < 25 || height > 297) throw new Error("Choose label dimensions between 30–210 mm wide and 25–297 mm high.");
  const scale = 12;
  const canvas = document.createElement("canvas");
  canvas.width = Math.round(width * scale); canvas.height = Math.round(height * scale);
  const context = canvas.getContext("2d")!;
  context.fillStyle = "white"; context.fillRect(0, 0, canvas.width, canvas.height);
  context.fillStyle = "black"; context.textAlign = "center";
  const text = (value: string, y: number, size: number, bold = false) => {
    let pixels = size * scale;
    do { context.font = `${bold ? "bold " : ""}${pixels}px Arial`; if (context.measureText(value).width <= canvas.width - 4 * scale) break; pixels--; } while (pixels >= 1.8 * scale);
    if (context.measureText(value).width > canvas.width - 4 * scale) throw new Error("Label text is too long. Increase the label width.");
    context.fillText(value, canvas.width / 2, y * scale);
  };
  text("AeroSoft", 4.5, 3.5, true);
  const articleLabel = product.label_kind === "article" || product.label_kind === "article_colour";
  text(articleLabel ? product.article_number : `Article ${product.article_number}  |  Size ${product.size}`, 8, 2.5, true);
  text(articleLabel ? product.label_kind === "article_colour" ? product.colour : product.audience || "" : [product.colour, product.audience, product.category].filter(Boolean).join(" | "), 11, 2.3);
  const bars = document.createElement("canvas");
  const barHeight = Math.max(8, Math.min(18, height - 20));
  // JsBarcode treats a zero side margin as a fallback to `margin`. Keep the
  // overall margin zero and set only horizontal quiet zones explicitly.
  JsBarcode(bars, product.value, { format: "CODE128", width: 3, height: Math.round(barHeight * scale), margin: 0, marginLeft: 30, marginRight: 30, marginTop: 0, marginBottom: 0, displayValue: false, background: "#ffffff", lineColor: "#000000" });
  if (bars.width > canvas.width - 4 * scale) throw new Error(`Barcode ${product.value} needs a wider label (at least ${Math.ceil(bars.width / scale + 4)} mm).`);
  context.drawImage(bars, Math.round((canvas.width - bars.width) / 2), 12 * scale);
  if (!articleLabel) text(product.value, 12 + barHeight + 3, 2.2);
  return canvas;
}

export async function exportLabels(items: LabelItem[], settings: LabelSettings) {
  const { jsPDF } = await import("jspdf");
  const doc = new jsPDF({ unit: "mm", format: [settings.width, settings.height], orientation: settings.width > settings.height ? "landscape" : "portrait", compress: true });
  let pages = 0;
  for (const item of items) {
    const canvas = labelCanvas(item.snapshot, settings);
    for (let i = 0; i < item.quantity; i++) {
      if (pages++) doc.addPage([settings.width, settings.height], settings.width > settings.height ? "landscape" : "portrait");
      doc.addImage(canvas, "PNG", 0, 0, settings.width, settings.height);
    }
  }
  doc.save("AeroSoft-barcode-labels.pdf");
}

export function printLabels(popup: Window, items: LabelItem[], settings: LabelSettings) {
  const doc = popup.document;
  doc.title = "AeroSoft barcode labels";
  const style = doc.createElement("style");
  style.textContent = `@page{size:${settings.width}mm ${settings.height}mm;margin:0}body{margin:0}img{display:block;width:${settings.width}mm;height:${settings.height}mm;break-after:page;page-break-after:always}img:last-child{break-after:auto;page-break-after:auto}@media screen{body{background:#ddd}img{margin:8px auto}}`;
  doc.head.appendChild(style);
  const loaded: Promise<unknown>[] = [];
  for (const item of items) {
    const url = labelCanvas(item.snapshot, settings).toDataURL("image/png");
    for (let i = 0; i < item.quantity; i++) {
      const img = doc.createElement("img"); img.alt = item.snapshot.value;
      loaded.push(new Promise<void>((resolve, reject) => { img.onload = () => resolve(); img.onerror = () => reject(new Error("Unable to load label image.")); }));
      img.src = url; doc.body.appendChild(img);
    }
  }
  return Promise.all(loaded).then(() => { popup.focus(); popup.print(); });
}
