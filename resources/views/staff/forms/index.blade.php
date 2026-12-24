@extends('layouts.app')

@section('title', '申請管理')

@section('top_alert_props', 'container-fluid')

@section('content')
    <data-grid api-url="{{ route('staff.forms.api') }}" v-bind:key-translations="{
                            id: 'フォームID',
                            name: 'フォーム名',
                            is_public: '公開',
                            audience: '公開範囲',
                            answerableTags: '回答可能なタグ',
                            description: 'フォームの説明',
                            open_at: '受付開始日時',
                            close_at: '受付終了日時',
                            created_at: '作成日時',
                            updated_at: '更新日時',
                        }">
        <template v-slot:toolbar>
            <a class="btn is-primary" href="{{ route('staff.forms.create') }}">
                <i class="fas fa-plus fa-fw"></i>
                新規フォーム
            </a>
            <a class="btn is-primary-inverse is-no-shadow is-no-border" href="{{ route('staff.forms.export') }}" download>
                <i class="fas fa-file-csv fa-fw"></i>
                CSVで出力
            </a>
        </template>
        <template v-slot:activities="{ row, openEditorByUrl }">
            <icon-button
                v-bind:href="`{{ route('staff.forms.answers.index', ['form' => '__FORM__']) }}`.replace('__FORM__', row['id'])"
                title="回答一覧・設定">
                <i class="far fa-eye fa-fw"></i>
            </icon-button>
            <form-with-confirm
                v-bind:action="`{{ route('staff.forms.copy', ['form' => '__FORM__']) }}`.replace('__FORM__', row['id'])"
                method="post"
                v-bind:confirm-message="`フォーム「${row['name']}」を複製しますか？

• 設問は全て複製されます
• 「${row['name']}のコピー」という名前のフォームが作成されます
• 「${row['name']}のコピー」は非公開です。後から必要に応じて設定を変更してください`"
                inline>
                @csrf
                <icon-button submit title="複製">
                    <i class="far fa-copy fa-fw"></i>
                </icon-button>
            </form-with-confirm>
            <form-with-confirm
                v-bind:action="`{{ route('staff.forms.destroy', ['form' => '__FORM__']) }}`.replace('__FORM__', row['id'])"
                method="post" v-bind:confirm-message="`フォーム「${row['name']}」を削除しますか？

• 設問、回答は全て削除されます`" inline>
                @method('delete')
                @csrf
                <icon-button submit title="削除">
                    <i class="fas fa-trash fa-fw"></i>
                </icon-button>
            </form-with-confirm>
        </template>
        <template v-slot:td="{ row, keyName }">
            <template v-if="keyName === 'name' || keyName === 'id'">
                {{-- ID・フォーム名 --}}
                <a
                    v-bind:href="`{{ route('staff.forms.answers.index', ['form' => '__FORM__']) }}`.replace('__FORM__', row['id'])"
                    v-text="row[keyName]">
                </a>
            </template>
            <template v-else-if="keyName === 'audience'">
                {{-- 公開範囲 --}}
                <template v-if="row[keyName] === 'everyone'">すべての企画</template>
                <template v-else-if="row[keyName] === 'selected'">選んだタグ・企画のみ</template>
            </template>
            <template v-else-if="keyName === 'answerableTags'">
                {{-- 閲覧可能なタグ --}}
                <template v-for="tag in row[keyName]" v-bind:key="tag.id">
                    <app-badge primary strong>
                        <span v-text="tag.name"></span>
                    </app-badge>&nbsp;
                </template>
                <span class="text-muted" v-if="row[keyName].length === 0">
                    全体に公開
                </span>
            </template>
            <template v-else-if="row[keyName] === true">
                <strong>はい</strong>
            </template>
            <template v-else-if="row[keyName] === false">
                -
            </template>
            <template v-else>
                <span v-text="row[keyName]"></span>
            </template>
        </template>
    </data-grid>
@endsection
