import xss from "xss";

const { filterXSS, getDefaultWhiteList, getDefaultCSSWhiteList, safeAttrValue } = xss;

const CSS_WHITE_LIST = {
  ...getDefaultCSSWhiteList(),
  display: true,
  visibility: true,
  opacity: true,
  overflow: true,
  "overflow-x": true,
  "overflow-y": true,
};

const COMMON_SAFE_ATTRS = ["id", "class", "title", "dir", "lang", "style", "hidden", "data-line"];

function buildWhiteList() {
  const base = getDefaultWhiteList();
  const list = {};

  for (const [tag, attrs] of Object.entries(base)) {
    list[tag] = Array.from(new Set([...attrs, ...COMMON_SAFE_ATTRS]));
  }

  list.a = Array.from(new Set([...(list.a || []), "rel"]));
  list.iframe = [
    "src",
    "width",
    "height",
    "frameborder",
    "name",
    "scrolling",
    "allowfullscreen",
    "loading",
    "referrerpolicy",
    ...COMMON_SAFE_ATTRS,
  ];
  list.source = ["src", "type", "media", ...COMMON_SAFE_ATTRS];
  list.time = ["datetime", ...COMMON_SAFE_ATTRS];
  list.wbr = [...COMMON_SAFE_ATTRS];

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

// サーバー側の ParseMarkdownService（HTMLPurifier）と許可範囲を揃え、
// 既存の安全な HTML（iframe、video、id 属性など）を残しつつ
// script・style・on* 属性・javascript:/data: URL・iframe srcdoc を除去する
export default function sanitizeMarkdownHtml(html) {
  return filterXSS(html || "", {
    whiteList: WHITE_LIST,
    css: {
      whiteList: CSS_WHITE_LIST,
    },
    stripIgnoreTag: true,
    stripIgnoreTagBody: ["script", "style"],
    onTagAttr(tag, name, value) {
      if (tag === "iframe" && name === "src") {
        const sanitized = safeAttrValue(tag, "src", value);
        if (!/^https?:\/\//i.test(sanitized)) {
          return "";
        }
        return `src="${sanitized}"`;
      }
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
