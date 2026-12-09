// SPDX-License-Identifier: MIT
/**
 * @fileoverview Safe Markdown subset renderer.
 *
 * Invariant: every character of the input is HTML-escaped before any tag is
 * emitted. Only a fixed set of tags is generated, links are restricted to
 * http(s) and root-relative URLs, and raw HTML is never passed through.
 * The result may therefore be assigned with innerHTML.
 */

const ESCAPES = {
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;',
};

export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, (character) => ESCAPES[character]);
}

function splitRow(line) {
  return line
    .trim()
    .replace(/^\|/, '')
    .replace(/\|$/, '')
    .split('|')
    .map((cell) => cell.trim());
}

export function renderMarkdown(source) {
  let text = String(source ?? '')
    .replace(/\r\n?/g, '\n')
    .replace(/\u0000/g, '');

  const blocks = [];
  text = text.replace(/```[a-zA-Z0-9_-]*\n([\s\S]*?)```/g, (_, code) => {
    blocks.push(`<pre><code>${escapeHtml(code.replace(/\n$/, ''))}</code></pre>`);
    return `\u0000BLOCK${blocks.length - 1}\u0000`;
  });

  text = escapeHtml(text);

  const codes = [];
  text = text.replace(/`([^`\n]+)`/g, (_, code) => {
    codes.push(`<code>${code}</code>`);
    return `\u0000CODE${codes.length - 1}\u0000`;
  });

  text = text.replace(/\[([^\]\n]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]*)\)/g, (_, label, url) => {
    const target = url.startsWith('/') ? url : url;
    return `<a href="${target}" rel="noopener noreferrer" target="_blank">${label}</a>`;
  });

  text = text.replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>');
  text = text.replace(/(^|[^\w*])\*([^*\n]+)\*(?![\w*])/g, '$1<em>$2</em>');
  text = text.replace(/(^|[^\w_])_([^_\n]+)_(?![\w_])/g, '$1<em>$2</em>');

  const lines = text.split('\n');
  const output = [];
  let list = null;
  let paragraph = [];

  const flushParagraph = () => {
    if (paragraph.length) {
      output.push(`<p>${paragraph.join('<br>')}</p>`);
      paragraph = [];
    }
  };
  const closeList = () => {
    if (list) {
      output.push(`</${list}>`);
      list = null;
    }
  };

  for (let index = 0; index < lines.length; index += 1) {
    const line = lines[index];

    if (/^\u0000BLOCK\d+\u0000$/.test(line.trim())) {
      flushParagraph();
      closeList();
      output.push(line.trim());
      continue;
    }

    // Pipe table: header row followed by a separator row.
    if (/^\s*\|/.test(line) && /^\s*\|[\s:|-]+\|?\s*$/.test(lines[index + 1] || '')) {
      flushParagraph();
      closeList();
      const header = splitRow(line);
      index += 1;
      const rows = [];
      while (index + 1 < lines.length && /^\s*\|/.test(lines[index + 1])) {
        index += 1;
        rows.push(splitRow(lines[index]));
      }
      output.push(
        `<table><thead><tr>${header
          .map((cell) => `<th>${cell}</th>`)
          .join('')}</tr></thead><tbody>${rows
          .map((row) => `<tr>${row.map((cell) => `<td>${cell}</td>`).join('')}</tr>`)
          .join('')}</tbody></table>`,
      );
      continue;
    }

    if (/^\s*---+\s*$/.test(line)) {
      flushParagraph();
      closeList();
      output.push('<hr>');
      continue;
    }

    const heading = /^(#{2,4})\s+(.+)$/.exec(line);
    if (heading) {
      flushParagraph();
      closeList();
      const level = heading[1].length;
      output.push(`<h${level}>${heading[2]}</h${level}>`);
      continue;
    }

    const quote = /^&gt;\s?(.*)$/.exec(line);
    if (quote) {
      flushParagraph();
      closeList();
      output.push(`<blockquote>${quote[1]}</blockquote>`);
      continue;
    }

    const unordered = /^\s*[-*]\s+(.+)$/.exec(line);
    if (unordered) {
      flushParagraph();
      if (list !== 'ul') {
        closeList();
        output.push('<ul>');
        list = 'ul';
      }
      output.push(`<li>${unordered[1]}</li>`);
      continue;
    }

    const ordered = /^\s*\d+[.)]\s+(.+)$/.exec(line);
    if (ordered) {
      flushParagraph();
      if (list !== 'ol') {
        closeList();
        output.push('<ol>');
        list = 'ol';
      }
      output.push(`<li>${ordered[1]}</li>`);
      continue;
    }

    if (!line.trim()) {
      flushParagraph();
      closeList();
      continue;
    }

    paragraph.push(line);
  }

  flushParagraph();
  closeList();

  let html = output.join('\n');
  html = html.replace(/\u0000BLOCK(\d+)\u0000/g, (_, index) => blocks[Number(index)] ?? '');
  html = html.replace(/\u0000CODE(\d+)\u0000/g, (_, index) => codes[Number(index)] ?? '');
  return html;
}

export function renderMarkdownInto(element, source) {
  element.innerHTML = renderMarkdown(source);
  element.classList.add('markdown');
  return element;
}

export function markdownElement(source) {
  const element = document.createElement('div');
  element.className = 'markdown';
  element.innerHTML = renderMarkdown(source);
  return element;
}
