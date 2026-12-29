# LiveStreamDb の作業指針

## 基本方針

- 作業開始時に、同じディレクトリの `AGENTS.md` を読み、そこに記載された共通ルールも適用する
- 回答、作業報告、追加する説明文は日本語で記述する
- 作業範囲はこのリポジトリ内とする。特別な指示がない限り、上位フォルダを読まない
- 作業開始時に `git status --short` を確認し、既存の変更や未追跡ファイルを上書き・削除しない
- 既存の設計、命名、依存関係を優先し、依頼と無関係な変更や一括整形を行わない
- コマンドの許可を求める必要がある場合は、その意味と実行理由を日本語で説明する
- レビューでは問題がある前提で、異常系、境界値、データ消失、認証の迂回を検証する

## プロジェクトの構成

YouTube、TwitCasting、Twitch の動画・配信情報を、Webhook と定期更新で収集し、スケジュール API として提供する PHP アプリケーション

- 実行環境：PHP 8.5.14、Composer、Nginx、MariaDB。バージョンの正本は `composer.json` と Docker の設定
- `src/Domain`：エンティティ、値オブジェクト、Repository インターフェース
- `src/Application`：情報更新、Webhook 処理、スケジュール取得などのユースケース
- `src/Infrastructure`：PDO による永続化、外部 API、HTTP、ログ、ジョブロック
- `src/Http`：ルーター、コントローラー、レスポンス、CORS、API キー認証
- `src/Console/Command` と `bin/console`：定期処理・手動実行の入口
- `config/dependencies.php`：PHP-DI の依存関係定義。`config/routes`：HTTP ルート定義
- `bootstrap`：環境変数の読み込みと DI コンテナの構築。`public/index.php`：HTTP の入口
- `database/migrations`：DB スキーマと初期化。`database/seeds`：初期データ
- `tests/Unit`：外部 I/O を行わない単体テスト。`tests/Integration`：DB を使用する結合テスト

変更する機能に応じて [README.md](README.md)、[仕様書](docs/仕様/仕様書.md)、[API 一覧](docs/仕様/API一覧.md)、[テスト手順](docs/開発/テスト.md) を確認する

## PHP のコーディング規約

- 詳細は [コーディング規約](docs/開発/コーディング規約.md) に従う
- `phpcs.xml` の PSR-12 と `.editorconfig` を優先する。PHP は UTF-8、スペース 4 個でインデントする
- PHP ファイルには `declare(strict_types=1);` を記述する
- PSR-4 に従い、アプリケーションは `App\`、テストは `Tests\` 配下に配置する
- クラス・インターフェースは PascalCase、メソッド・プロパティ・引数は camelCase。インターフェースには既存の `Interface` サフィックスを使う
- 型宣言と null 許容を明示し、PHPDoc は実装、DB の型、インターフェースと一致させる
- 新規・変更する複数件取得の `find` は原則 `list<T>`、単一件取得は `?T` とする。ID 検索・グループ化は必要な処理で明示する
- 現在は ID キーの連想配列を返す関数もある。戻り値の統一時は呼び出し側とテストを同時に更新し、グループの ID などの情報を失わないようにする
- 各要素が連想配列の場合は `list<array{...}>` などで構造を記述する。配列の要素型を省略しない
- コントローラーは HTTP の入出力を担当し、業務処理は Application、DB・外部 API 処理は Infrastructure に置く
- 依存関係はコンストラクター注入し、既存のインターフェースと DI 定義を使用する
- ログは PSR の `LoggerInterface` と既存の Monolog／`ContextLogger` を使用する
- 新規パッケージは標準 API と既存依存で代替できない場合に限り検討し、必要性、保守状況、ライセンス、セキュリティを確認する。`composer.lock` を維持する
- `vendor` や生成済みファイルは直接編集しない

## データと外部 API

- DB アクセスは既存の `Connection` と PDO を使用し、入力値はプレースホルダーにバインドする
- DB の日時は UTC とし、変換は `DatabaseDateTime` を使用する。業務上の日付の区切りは日本時間の午前 0 時とする
- 保持期間・スケジュール表示範囲は `docs/仕様/仕様書.md` と対応する実装を照合し、変更時に両方を更新する
- 外部 API の通信失敗を理由に既存データを削除しない。一部のリクエストが失敗しても、残りの更新は試みる
- YouTube の動画情報は最大 50 件単位で取得する。取得に成功したレスポンスに対象 ID が含まれない場合と、通信失敗を区別する
- Webhook の更新対象 ID は、対応する取得・処理が成功したときに消費する
- ジョブの排他制御は既存の `JobLock` と `JobLockName` を使用する。同じ種別は重複実行を防ぎ、異なる種別を不要にブロックしない
- 既存 DB の変更が必要な場合は番号付きのマイグレーションを追加する。初期化用マイグレーションは既存ボリュームへ自動適用されないことに注意する
- 開発用・本番用 DB の削除や `docker compose down -v` などのデータ消去操作は、明示的な依頼なしに実行しない

## HTTP と認証

- `/api` と `/api/*` は `API_ACCESS_KEY` と一致するリクエストボディ（`application/x-www-form-urlencoded`）の `key` で認証する。クエリの `key` は使用しない
- `/api/webhooks/*` は API キー認証の対象外とし、各プラットフォームの既存の署名・検証処理を維持する。似た名前のパスへ例外を拡張しない
- 未設定・空・不一致・配列形式のキーは `404` と `{"error":"Not Found"}` を返す
- 認証は OPTIONS を含む全 HTTP メソッドに適用し、コントローラー実行、405 応答、CORS プリフライト応答より前に判定する
- Cloudflare Pages Function がサーバー側でキーを付与する運用を想定する。ボディ認証を独断でヘッダー認証やクエリ認証へ変更しない
- 監査用アクセスログにクエリを記録する運用は意図された仕様。ただし、実際のキー、トークン、DB パスワード、`.env` の内容を回答・検証ログ・リポジトリへ出力しない
- 設定を追加・変更した場合は `.env.template`、必要に応じて `docker-compose.yaml`、README、API ドキュメントを更新する
- 環境変数は `bootstrap/environment.php` の既存の優先順位を維持する。Compose の環境変数変更は PHP コンテナの再作成が必要になる

## 品質確認

PHP と Composer の確認は原則 PHP コンテナ内で行う<br>
以下はリポジトリ直下で実行する

```powershell
# 単体テスト
docker compose exec -T php vendor/bin/phpunit --testsuite Unit

# 結合テストを含む全テスト
docker compose exec -T php composer test

# コーディング規約
docker compose exec -T php composer lint:style

# 静的解析（レベルは phpstan.neon に従う）
docker compose exec -T php vendor/bin/phpstan analyse --no-progress

# 差分の空白チェック（既存の CRLF を許容）
git -c core.whitespace=cr-at-eol diff --check
```

- 不具合修正では可能な限り再現条件を確認し、意味のある回帰テストを追加する
- 結合テストはデータを削除・再投入するため、接続先が専用のテスト DB であることを確認する
- 現在の結合テストは `TEST_DB_*` を優先し、指定がなければ `DB_*` を使い、DB 名に `_test` を付ける。`TEST_DB_NAME` に開発用・本番用 DB を指定しない
- 実行できなかった確認、既存エラー、新規エラーを区別して報告する。チェックを通すために規則を弱めたり、無関係な既存エラーを修正したりしない
- ドキュメントのみの変更ではリンク、コマンド、設定名、実装との整合性、差分を確認し、不要なアプリケーションテストは追加しない

## 完了報告

- 完了時は変更内容、確認結果、未実施項目、残存エラーを日本語で報告する
