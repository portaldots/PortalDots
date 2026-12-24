<?php

namespace App\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Request;
use App\Services\Circles\SelectorService;

class BladeServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot(SelectorService $selectorService)
    {
        // スタッフページかどうかを Blade 上で判断できるようにする
        // @staffpage 〜 @endstaffpage
        // の中は、スタッフページの場合のみ表示される
        Blade::if('staffpage', function () {
            return Request::is('staff*') || Request::is('admin*');
        });

        // 渡された引数の文字列をMarkdownとして解釈し、
        // HTMLに変換した文字列を表示する（Vue のインDOMコンパイル対象外とするため v-pre で囲む）
        Blade::directive('markdown', function ($expression) {
            return "<?php \$__pdMarkdown = App\\Services\\Utils\\ParseMarkdownService::render($expression);"
                . " echo \$__pdMarkdown === '' ? '' : '<div v-pre>' . \$__pdMarkdown . '</div>'; ?>";
        });

        // 渡された引数の文字列を先頭100文字のみのこし、
        // 残りを「...」で省略する
        Blade::directive('summary', function ($expression) {
            return "<?php echo e(App\Services\Utils\FormatTextService::summary($expression)); ?>";
        });

        // 渡された引数の日付文字列をY年n月d日(曜日) H:i 形式の日付文字列にする
        Blade::directive('datetime', function ($expression) {
            return "<?php echo e(App\Services\Utils\FormatTextService::datetime($expression)); ?>";
        });

        // 渡された引数の曜日番号を曜日文字列にする
        Blade::directive('dayByDayId', function ($expression) {
            return "<?php echo e(App\Services\Utils\FormatTextService::getDayByDayId((int)($expression), true)); ?>";
        });

        // 渡された引数のバイト数値からユーザーフレンドリーなファイルサイズ文字列にする
        Blade::directive('filesize', function ($expression) {
            return "<?php echo e(App\Services\Utils\FormatTextService::filesize((int)($expression))); ?>";
        });
    }
}
