<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Staff;

use App\Eloquents\Form;
use App\Eloquents\ParticipationType;
use App\Eloquents\Question;
use App\Eloquents\User;
use App\GridMakers\AnswersGridMaker;
use App\GridMakers\CirclesGridMaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DataGridKeyTranslationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    public function setUp(): void
    {
        parent::setUp();

        $this->admin = factory(User::class)->states('staff')->create([
            'is_admin' => true,
        ]);
    }

    /**
     * HTML の <data-grid> から v-bind:key-translations 属性値を取得し JSON として検証する。
     *
     * @return array<string, mixed>
     */
    private function extractKeyTranslations(string $html): array
    {
        $matched = preg_match(
            '/<data-grid\b[^>]*\bv-bind:key-translations="([^"]*)"/s',
            $html,
            $matches
        );
        $this->assertSame(1, $matched, 'data-grid に v-bind:key-translations 属性が見つかりません');

        $decodedAttr = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $translations = json_decode($decodedAttr, true);

        $this->assertIsArray(
            $translations,
            'v-bind:key-translations は有効な JSON オブジェクトとして出力される必要があります'
        );

        return $translations;
    }

    #[Test]
    public function 回答一覧のkey_translationsで引用符やバックスラッシュを含む設問名が1つの文字列として出力される(): void
    {
        $form = factory(Form::class)->create();
        $questionName = "希望'時間帯\"確認\\テスト";
        $question = factory(Question::class)->create([
            'form_id' => $form->id,
            'name' => $questionName,
            'type' => 'text',
        ]);
        $emptyQuestion = factory(Question::class)->create([
            'form_id' => $form->id,
            'name' => null,
            'type' => 'text',
        ]);

        $response = $this->actingAs($this->admin)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.forms.answers.index', ['form' => $form]));

        $response->assertStatus(200);

        $translations = $this->extractKeyTranslations($response->getContent());
        $this->assertSame(
            $questionName,
            $translations[AnswersGridMaker::FORM_QUESTIONS_KEY_PREFIX . $question->id] ?? null
        );
        $this->assertSame(
            '',
            $translations[AnswersGridMaker::FORM_QUESTIONS_KEY_PREFIX . $emptyQuestion->id] ?? null
        );
    }

    #[Test]
    public function 参加種別の企画一覧のkey_translationsで設問名と設定値が1つの文字列として出力される(): void
    {
        $studentIdName = "学籍'番号\\確認";
        config(['portal.student_id_name' => $studentIdName]);

        $form = factory(Form::class)->create();
        $questionName = "企画'設問\"確認\\値";
        $question = factory(Question::class)->create([
            'form_id' => $form->id,
            'name' => $questionName,
            'type' => 'text',
        ]);
        $participationType = ParticipationType::factory()->create([
            'form_id' => $form->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.circles.participation_types.index', ['participation_type' => $participationType]));

        $response->assertStatus(200);

        $translations = $this->extractKeyTranslations($response->getContent());
        $this->assertSame(
            $questionName,
            $translations[CirclesGridMaker::PARTICIPATION_FORM_QUESTIONS_KEY_PREFIX . $question->id] ?? null
        );
        $this->assertSame($studentIdName, $translations['status_set_by.student_id'] ?? null);
    }

    #[Test]
    public function スタッフ権限一覧とユーザー一覧のkey_translationsで設定値が1つの文字列として出力される(): void
    {
        $studentIdName = "学籍'番号\\確認";
        $univemailName = "大学'メール\"確認\\値";
        config([
            'portal.student_id_name' => $studentIdName,
            'portal.univemail_name' => $univemailName,
        ]);

        $permissionsResponse = $this->actingAs($this->admin)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.permissions.index'));
        $permissionsResponse->assertStatus(200);

        $permissionsTranslations = $this->extractKeyTranslations($permissionsResponse->getContent());
        $this->assertSame($studentIdName, $permissionsTranslations['student_id'] ?? null);

        $usersResponse = $this->actingAs($this->admin)
            ->withSession(['staff_authorized' => true])
            ->get(route('staff.users.index'));
        $usersResponse->assertStatus(200);

        $usersTranslations = $this->extractKeyTranslations($usersResponse->getContent());
        $this->assertSame($studentIdName, $usersTranslations['student_id'] ?? null);
        $this->assertSame($univemailName, $usersTranslations['univemail'] ?? null);
    }
}
