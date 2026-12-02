/**
 * Captions, highlights and title cards drawn into the page, so a recorded demo carries them
 * without any video editing. Everything lives in one fixed layer that is re-created after a
 * navigation, and never intercepts clicks.
 */
import type { Locator, Page } from '@playwright/test';

const LAYER_ID = 'pf-demo-layer';

/** How long a caption stays readable: about 15 characters a second, never under 2.5 s. */
export function readingTime(text: string): number {
  return Math.max(2_500, Math.round((text.length / 15) * 1000));
}

async function ensureLayer(page: Page): Promise<void> {
  await page.evaluate((id) => {
    if (document.getElementById(id)) return;
    const layer = document.createElement('div');
    layer.id = id;
    layer.style.cssText =
      'position:fixed;inset:0;pointer-events:none;z-index:2147483647;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;';
    document.documentElement.appendChild(layer);
  }, LAYER_ID);
}

/** Shows a subtitle at the bottom of the frame and keeps it on screen for its reading time. */
export async function caption(page: Page, text: string, holdMs = readingTime(text)): Promise<void> {
  await ensureLayer(page);
  await page.evaluate(
    ({ id, text }) => {
      const layer = document.getElementById(id)!;
      layer.querySelector('[data-pf-caption]')?.remove();
      const box = document.createElement('div');
      box.dataset.pfCaption = '1';
      box.textContent = text;
      box.style.cssText =
        'position:absolute;left:50%;bottom:28px;transform:translateX(-50%);max-width:86%;' +
        'background:rgba(15,23,42,.88);color:#fff;font-size:22px;line-height:1.35;' +
        'padding:12px 20px;border-radius:10px;text-align:center;box-shadow:0 6px 24px rgba(0,0,0,.35);';
      layer.appendChild(box);
    },
    { id: LAYER_ID, text }
  );
  await page.waitForTimeout(holdMs);
}

/** Outlines an element (scrolled into view first) with an optional label above it. */
export async function highlight(page: Page, target: Locator, label?: string): Promise<void> {
  await target.scrollIntoViewIfNeeded();
  await page.waitForTimeout(300);
  const box = await target.boundingBox();
  if (box === null) return;
  await ensureLayer(page);
  await page.evaluate(
    ({ id, box, label }) => {
      const layer = document.getElementById(id)!;
      layer.querySelectorAll('[data-pf-highlight]').forEach((el) => el.remove());
      const pad = 6;
      const ring = document.createElement('div');
      ring.dataset.pfHighlight = '1';
      ring.style.cssText =
        `position:absolute;left:${box.x - pad}px;top:${box.y - pad}px;` +
        `width:${box.width + pad * 2}px;height:${box.height + pad * 2}px;` +
        'border:4px solid #f43f5e;border-radius:10px;box-shadow:0 0 0 9999px rgba(15,23,42,.25);';
      layer.appendChild(ring);
      if (label) {
        const tag = document.createElement('div');
        tag.dataset.pfHighlight = '1';
        tag.textContent = label;
        tag.style.cssText =
          `position:absolute;left:${box.x - pad}px;top:${Math.max(4, box.y - pad - 38)}px;` +
          'background:#f43f5e;color:#fff;font-size:16px;font-weight:600;padding:6px 10px;border-radius:6px;';
        layer.appendChild(tag);
      }
    },
    { id: LAYER_ID, box, label: label ?? null }
  );
}

/** Removes the outline and the caption. */
export async function clearOverlay(page: Page): Promise<void> {
  await page.evaluate((id) => document.getElementById(id)?.replaceChildren(), LAYER_ID).catch(() => {});
}

/** How long the opening card stays up: the viewer reads the title and the demo moves on. */
export const INTRO_MS = 2_000;

/** A full-frame card: a title and lines of text, held for the reading time of the lines. */
export async function titleCard(page: Page, title: string, lines: string[], holdMs?: number): Promise<void> {
  const escape = (s: string) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]!);
  await page.setContent(
    `<!doctype html><html><body style="margin:0;height:100vh;display:flex;align-items:center;justify-content:center;
      background:#0f172a;color:#e2e8f0;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif">
      <div style="max-width:960px;padding:40px">
        <h1 style="font-size:40px;margin:0 0 24px;color:#fff">${escape(title)}</h1>
        ${lines.map((l) => `<p style="font-size:24px;line-height:1.5;margin:0 0 12px">${escape(l)}</p>`).join('')}
      </div></body></html>`
  );
  await page.waitForTimeout(holdMs ?? readingTime(title + lines.join(' ')));
}

export interface LogRow {
  event: string;
  outcome: string;
  detail: string;
  /** Rows marked as the change are outlined in the card. */
  changed?: boolean;
  /** Green when true, red when false; by default green for outcomes starting with "Sent". */
  ok?: boolean;
}

/**
 * Renders what the plugin's debug log recorded as a table, since server-side events are not
 * visible on the storefront itself.
 */
export interface CardOptions {
  /** Small line above the title; defaults to the debug-log label. */
  kicker?: string;
  /** Column headings; defaults to Event / Result / Consent block. */
  headers?: [string, string, string];
}

export async function logCard(
  page: Page,
  title: string,
  rows: LogRow[],
  note: string,
  options: CardOptions = {}
): Promise<void> {
  const kicker = options.kicker ?? 'PixelFlow plugin debug log (server side)';
  const [h1, h2, h3] = options.headers ?? ['Event', 'Result', 'Consent block'];
  const escape = (s: string) => s.replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[c]!);
  const body = rows
    .map(
      (r) =>
        `<tr style="${r.changed ? 'outline:4px solid #f43f5e;outline-offset:-2px;' : ''}">
          <td style="padding:12px 16px">${escape(r.event)}</td>
          <td style="padding:12px 16px;font-weight:600;color:${(r.ok ?? r.outcome.startsWith('Sent')) ? '#16a34a' : '#dc2626'}">${escape(r.outcome)}</td>
          <td style="padding:12px 16px;font-family:ui-monospace,monospace">${escape(r.detail)}</td></tr>`
    )
    .join('');
  await page.setContent(
    `<!doctype html><html><body style="margin:0;padding:48px;background:#f8fafc;color:#0f172a;
      font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif">
      <div style="font-size:14px;color:#64748b;margin-bottom:8px">${escape(kicker)}</div>
      <h1 style="font-size:30px;margin:0 0 24px">${escape(title)}</h1>
      <table style="border-collapse:collapse;background:#fff;font-size:20px;box-shadow:0 2px 12px rgba(0,0,0,.08)">
        <thead><tr style="background:#e2e8f0;text-align:left">
          <th style="padding:12px 16px">${escape(h1)}</th><th style="padding:12px 16px">${escape(h2)}</th><th style="padding:12px 16px">${escape(h3)}</th></tr></thead>
        <tbody>${body}</tbody></table>
      <p style="font-size:20px;margin-top:28px;max-width:900px">${escape(note)}</p></body></html>`
  );
  await page.waitForTimeout(readingTime(note) + 1_500);
}

/** Hides other plugins' wp-admin notices and pointers, so the frame shows only what the demo is about. */
export async function hideAdminNoise(page: Page): Promise<void> {
  await page.addStyleTag({
    content:
      '.notice,.update-nag,.updated,.error,.woocommerce-message,.wp-pointer,.e-notice,' +
      '#wpbody-content > div[class*="notice"],#wpbody-content > div[id*="notice"]{display:none!important}',
  });
}
