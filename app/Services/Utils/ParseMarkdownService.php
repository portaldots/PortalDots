<?php

declare(strict_types=1);

namespace App\Services\Utils;

use App;
use cebe\markdown\GithubMarkdown as Parser;
use HTMLPurifier;
use HTMLPurifier_AttrDef_HTML_Bool;
use HTMLPurifier_Config;

class ParseMarkdownService
{
    /**
     * @var HTMLPurifier|null
     */
    private static $purifier;

    public static function render(?string $markdown): string
    {
        if (empty($markdown)) {
            return '';
        }
        $parser = App::make(Parser::class);
        $parser->enableNewlines = true;
        return self::purifier()->purify($parser->parse($markdown));
    }

    /**
     * Markdown 内に書かれた HTML から、script 要素、on* 属性、javascript: URL など
     * スクリプトを実行できる記述を取り除くための HTMLPurifier
     */
    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $config = HTMLPurifier_Config::createDefault();
            // 定義キャッシュをファイルに書き出さない（storage の書込権限に依存させない）
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.DefinitionID', 'portaldots-markdown');
            $config->set('HTML.DefinitionRev', 2);
            $config->set('Attr.AllowedFrameTargets', ['_blank']);
            // 既存本文のページ内リンク用 id 属性（日本語・数字始まりを含む）を維持する
            $config->set('Attr.EnableID', true);
            $config->set('Attr.ID.HTML5', true);
            // 既存本文の display:none / visibility:hidden 等による非表示指定を維持する
            $config->set('CSS.AllowTricky', true);
            // 既存本文の外部埋め込み iframe（YouTube / Google マップ等）を http(s) に限定して許可する
            $config->set('HTML.SafeIframe', true);
            $config->set('URI.SafeIframeRegexp', '%^https?://%');
            $config->set('URI.AllowedSchemes', [
                'http' => true,
                'https' => true,
                'mailto' => true,
                'tel' => true,
            ]);

            $def = $config->maybeGetRawHTMLDefinition();
            if ($def !== null) {
                $def->info_global_attr['hidden'] = new HTMLPurifier_AttrDef_HTML_Bool('hidden');
                $def->addAttribute('iframe', 'allowfullscreen', 'Bool#allowfullscreen');
                $def->addAttribute('iframe', 'loading', 'Enum#lazy,eager');
                $def->addAttribute(
                    'iframe',
                    'referrerpolicy',
                    'Enum#no-referrer,no-referrer-when-downgrade,origin,origin-when-cross-origin,'
                    . 'same-origin,strict-origin,strict-origin-when-cross-origin,unsafe-url'
                );
                $def->addAttribute('img', 'loading', 'Enum#lazy,eager');

                $def->addElement('video', 'Block', 'Flow', 'Common', [
                    'src' => 'URI',
                    'poster' => 'URI',
                    'width' => 'Length',
                    'height' => 'Length',
                    'controls' => 'Bool',
                    'autoplay' => 'Bool',
                    'loop' => 'Bool',
                    'muted' => 'Bool',
                    'playsinline' => 'Bool',
                    'preload' => 'Enum#none,metadata,auto',
                    'crossorigin' => 'Enum#anonymous,use-credentials',
                ]);
                $def->addElement('audio', 'Block', 'Flow', 'Common', [
                    'src' => 'URI',
                    'controls' => 'Bool',
                    'autoplay' => 'Bool',
                    'loop' => 'Bool',
                    'muted' => 'Bool',
                    'preload' => 'Enum#none,metadata,auto',
                    'crossorigin' => 'Enum#anonymous,use-credentials',
                ]);
                $def->addElement('source', 'Block', 'Empty', 'Core', [
                    'src' => 'URI',
                    'type' => 'Text',
                    'media' => 'Text',
                ]);
                $def->addElement('details', 'Block', 'Flow', 'Common', [
                    'open' => 'Bool',
                ]);
                $def->addElement('summary', 'Block', 'Flow', 'Common');
                $def->addElement('figure', 'Block', 'Flow', 'Common');
                $def->addElement('figcaption', 'Block', 'Flow', 'Common');
                $def->addElement('section', 'Block', 'Flow', 'Common');
                $def->addElement('article', 'Block', 'Flow', 'Common');
                $def->addElement('aside', 'Block', 'Flow', 'Common');
                $def->addElement('header', 'Block', 'Flow', 'Common');
                $def->addElement('footer', 'Block', 'Flow', 'Common');
                $def->addElement('nav', 'Block', 'Flow', 'Common');
                $def->addElement('mark', 'Inline', 'Inline', 'Common');
                $def->addElement('time', 'Inline', 'Inline', 'Common', [
                    'datetime' => 'Text',
                ]);
                $def->addElement('wbr', 'Inline', 'Empty', 'Core');
            }

            self::$purifier = new HTMLPurifier($config);
        }
        return self::$purifier;
    }
}
