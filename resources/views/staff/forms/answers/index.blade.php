@extends('layouts.app')

@section('title', '申請管理')

@section('top_alert_props', 'container-fluid')

@section('navbar')
    <app-nav-bar-back href="{{ route('staff.forms.index') }}">
        申請管理
    </app-nav-bar-back>
@endsection

@section('content')
    @include('includes.staff_answers_tab_strip', ['form_id' => $form->id])
    <app-header container-fluid>
        <template v-slot:title>
            {{ $form->name }}
            @if ($form->is_public)
                <app-badge success strong>公開</app-badge>
            @else
                <app-badge danger strong>非公開</app-badge>
            @endif
        </template>
        <div data-turbolinks="false" class="markdown">
            <p class="text-muted">
                受付期間 : @datetime($form->open_at)〜@datetime($form->close_at)
                @if (!$form->isOpen())
                    —
                    <strong class="text-danger">
                        <i class="fas fa-info-circle"></i>
                        受付期間外
                    </strong>
                @endif
                <br />
                @if ($form->audience === \App\Contracts\AudiencePolicy::SELECTED)
                    公開範囲 : 選んだタグ・企画のみ
                    @unless ($form->answerableTags->isEmpty())
                        （タグ : {{ $form->answerableTags->implode('name', ',') }}）
                    @endunless
                @else
                    全体に公開 — 企画に所属しているユーザー全員が回答可能
                @endif
            </p>
            @markdown($form->description)
        </div>
    </app-header>
    @php
        $key_translations = [
            'id' => '回答ID',
            'circle_id' => '提出した企画',
            'circle_id.id' => '企画ID',
            'circle_id.name' => '企画名',
            'circle_id.name_yomi' => '企画名(よみ)',
            'circle_id.group_name' => '企画を出店する団体の名称',
            'circle_id.group_name_yomi' => '企画を出店する団体の名称(よみ)',
            'circle_id.submitted_at' => '参加登録提出日時',
            'circle_id.status_set_at' => '登録受理状況設定日時',
            'circle_id.created_at' => '作成日時',
            'circle_id.updated_at' => '更新日時',
            'circle_id.notes' => 'スタッフ用メモ',
        ];
        if ($form->requires_review) {
            $key_translations += [
                'review_status' => '確認状況',
                'review_status.submitted' => '要確認',
                'review_status.returned' => '差し戻し中',
                'review_status.accepted' => '完了',
                'review_status.NULL' => '未提出',
            ];
        }
        $key_translations += [
            'created_at' => '作成日時',
            'updated_at' => '更新日時',
        ];
        if (isset($form)) {
            foreach ($form->questions as $question) {
                $key_translations[App\GridMakers\AnswersGridMaker::FORM_QUESTIONS_KEY_PREFIX . $question->id] =
                    (string) $question->name;
            }
        }
    @endphp
    <data-grid api-url="{{ route('staff.forms.answers.api', ['form' => $form]) }}"
        v-bind:key-translations="{{ json_encode($key_translations) }}">
        <template v-slot:toolbar>
            <a class="btn is-primary" href="{{ route('staff.forms.answers.create', ['form' => $form]) }}">
                <i class="fas fa-plus fa-fw"></i>
                新規回答
            </a>
            <a class="btn is-primary-inverse is-no-border"
                href="{{ route('staff.forms.answers.export', ['form' => $form]) }}" download>
                <i class="fas fa-file-csv fa-fw"></i>
                CSVで出力
            </a>
            <a class="btn is-primary-inverse is-no-border"
                href="{{ route('staff.forms.answers.uploads.index', ['form' => $form]) }}">
                <i class="far fa-file-archive fa-fw"></i>
                ファイルを一括ダウンロード
            </a>
            @if (empty($form->participationType))
                <a class="btn is-primary-inverse is-no-border"
                    href="{{ route('staff.forms.not_answered', ['form' => $form]) }}">
                    未提出企画を表示
                </a>
            @endif
        </template>
        <template v-slot:activities="{ row }">
            <icon-button
                v-bind:href="`{{ route('staff.forms.answers.edit', ['form' => $form, 'answer' => '__ANSWER__']) }}`.replace('__ANSWER__', row['id'])"
                title="編集">
                <i class="fas fa-pencil-alt fa-fw"></i>
            </icon-button>
            <form-with-confirm
                v-bind:action="`{{ route('staff.forms.answers.destroy', ['form' => $form, 'answer' => '__ANSWER__']) }}`.replace('__ANSWER__', row['id'])"
                method="post"
                v-bind:confirm-message="`この回答を削除しますか？

• 回答が削除されたという通知は${row['circle_id'].group_name}には送信されません。`" inline>
                @method('delete')
                @csrf
                <icon-button submit title="削除">
                    <i class="fas fa-trash fa-fw"></i>
                </icon-button>
            </form-with-confirm>
        </template>
        <template v-slot:td="{ row, keyName }">
            <template v-if="keyName === 'circle_id'">
                {{-- 企画 --}}
                <b><ruby><span v-text="row[keyName].name"></span><rt v-text="row[keyName].name_yomi"></rt></ruby></b> —
                <ruby class="text-muted"><span v-text="row[keyName].group_name"></span><rt v-text="row[keyName].group_name_yomi"></rt></ruby> (企画ID :
                <span v-text="row[keyName].id"></span>)
            </template>
            <template v-else-if="keyName === 'review_status'">
                {{-- 確認状況 --}}
                <span class="text-success" v-if="row[keyName] === 'accepted'">完了</span>
                <span class="text-danger" v-else-if="row[keyName] === 'returned'">差し戻し中</span>
                <span class="text-primary" v-else-if="row[keyName] === 'submitted'">要確認</span>
                <span class="text-muted" v-else>未提出</span>
            </template>
            <template v-else-if="keyName.includes('{{ App\GridMakers\AnswersGridMaker::FORM_QUESTIONS_KEY_PREFIX }}')">
                {{-- フォームへの回答 --}}
                <template v-if="row[keyName] && row[keyName].table_cells">
                    <div v-for="cell in row[keyName].table_cells" v-bind:key="cell.row + cell.column">
                        <span v-text="cell.label"></span>:
                        <a v-if="cell.file_url" v-bind:href="cell.file_url" target="_blank" rel="noopener noreferrer" v-text="cell.text"></a>
                        <span v-else style="white-space: pre-wrap" v-text="cell.text"></span>
                    </div>
                </template>
                <template v-if="row[keyName] && row[keyName].file_url">
                    <a v-bind:href="row[keyName].file_url" target="_blank" rel="noopener noreferrer">表示</a>
                </template>
                <template v-if="row[keyName] && row[keyName].join">
                    <span v-text="row[keyName].join(', ')"></span>
                </template>
            </template>
            <template v-else>
                <span v-text="row[keyName]"></span>
            </template>
        </template>
    </data-grid>
@endsection
