@extends('layouts.app')

@section('title', '配布資料管理')

@section('top_alert_props', 'container-fluid')

@section('content')
    <data-grid api-url="{{ route('staff.documents.api') }}" v-bind:key-translations="{
                id: '配布資料ID',
                name: '配布資料名',
                path: 'ファイル',
                size: 'サイズ(バイト)',
                extension: 'ファイル形式',
                version: '版',
                description: '説明',
                is_public: '公開',
                is_important: '重要',
                audience: '公開範囲',
                created_at: '作成日時',
                updated_at: '更新日時',
                notes: 'スタッフ用メモ',
            }">
        <template v-slot:toolbar>
            <a class="btn is-primary" href="{{ route('staff.documents.create') }}">
                <i class="fas fa-plus fa-fw"></i>
                新規配布資料
            </a>
            <a class="btn is-primary-inverse is-no-border" href="{{ route('staff.documents.export') }}" download>
                <i class="fas fa-file-csv fa-fw"></i>
                CSVで出力
            </a>
        </template>
        <template v-slot:activities="{ row, openEditorByUrl }">
            <form-with-confirm
                v-bind:action="`{{ route('staff.documents.destroy', ['document' => '__DOCUMENT__']) }}`.replace('__DOCUMENT__', row['id'])"
                method="post" v-bind:confirm-message="`配布資料「${row['name']}」を削除しますか？`">
                @method('delete')
                @csrf
                <icon-button button
                    v-on:click="() => openEditorByUrl(`{{ route('staff.documents.edit', ['document' => '__DOCUMENT__']) }}`.replace('__DOCUMENT__', row['id']))"
                    title="編集">
                    <i class="fas fa-pencil-alt fa-fw"></i>
                </icon-button>
                <icon-button submit title="削除">
                    <i class="fas fa-trash fa-fw"></i>
                </icon-button>
            </form-with-confirm>
        </template>
        <template v-slot:td="{ row, keyName }">
            <template v-if="keyName === 'path'">
                {{-- ファイル --}}
                <a v-bind:href="`{{ route('staff.documents.show', ['document' => '__DOCUMENT__']) }}`.replace('__DOCUMENT__', row['id'])"
                    target="_blank" rel="noopener noreferrer">表示</a>
            </template>
            <template v-else-if="keyName === 'audience'">
                {{-- 公開範囲 --}}
                <template v-if="row[keyName] === 'everyone'">誰でも（ログイン不要）</template>
                <template v-else-if="row[keyName] === 'signed_in'">ログインしているユーザー全員</template>
                <template v-else-if="row[keyName] === 'selected'">選んだタグ・企画のみ</template>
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
