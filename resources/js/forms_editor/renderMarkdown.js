import { marked } from "marked";
import sanitizeMarkdownHtml from "../v2/utils/sanitizeMarkdownHtml";

// プレビューでもサーバー側の ParseMarkdownService と同じく、安全な HTML を残しつつ
// on* 属性や javascript: URL などスクリプトを実行できる HTML を取り除く
export default function renderMarkdown(markdown) {
  return sanitizeMarkdownHtml(marked(markdown || ""));
}
