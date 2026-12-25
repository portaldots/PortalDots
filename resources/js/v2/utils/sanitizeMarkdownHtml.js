import xss from "xss";

const { filterXSS, getDefaultWhiteList, safeAttrValue } = xss;

// md-editor-v3 のプレビューでスクロール同期に使う data-line や見出しの id 等を維持しつつ、
// 公開画面（ParseMarkdownService）に合わせて iframe や危険な要素・属性・URL を除去する
const COMMON_SAFE_ATTRS = ["id", "class", "title", "dir", "lang", "data-line"];

const CSS_WHITE_LIST = {
  "text-align": /^(?:left|center|right)$/,
};

function buildWhiteList() {
  const base = getDefaultWhiteList();
  const list = {};

  for (const [tag, attrs] of Object.entries(base)) {
    list[tag] = Array.from(new Set([...attrs, ...COMMON_SAFE_ATTRS]));
  }

  list.a = Array.from(new Set([...(list.a || []), "rel"]));
  list.th = Array.from(new Set([...(list.th || []), "style"]));
  list.td = Array.from(new Set([...(list.td || []), "style"]));

  return list;
}

const WHITE_LIST = buildWhiteList();

function isAllowedGeneralUrl(value) {
  const trimmed = value.trim();
  if (trimmed === "#") {
    return true;
  }
  if (trimmed.startsWith("//")) {
    return false;
  }
  return (
    /^https?:\/\//i.test(trimmed) ||
    /^mailto:/i.test(trimmed) ||
    /^tel:/i.test(trimmed) ||
    trimmed.startsWith("/") ||
    trimmed.startsWith("./") ||
    trimmed.startsWith("../") ||
    trimmed.startsWith("#")
  );
}

export default function sanitizeMarkdownHtml(html) {
  return filterXSS(html || "", {
    whiteList: WHITE_LIST,
    css: {
      whiteList: CSS_WHITE_LIST,
    },
    stripIgnoreTag: true,
    stripIgnoreTagBody: ["script", "style"],
    onTagAttr(tag, name, value) {
      if (tag === "a" && name === "target") {
        return value.trim() === "_blank" ? 'target="_blank"' : "";
      }
      if (name === "href" || name === "src" || name === "poster" || name === "cite") {
        const sanitized = safeAttrValue(tag, "src", value);
        if (!sanitized || !isAllowedGeneralUrl(sanitized)) {
          return "";
        }
        return `${name}="${sanitized}"`;
      }
      return undefined;
    },
  });
}
