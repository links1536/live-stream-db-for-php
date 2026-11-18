# live-stream-db for PHP

[live-stream-db](https://github.com/links1536/live-stream-db) 

Cloudflare Workersの無料プランでの運用はCPU実行時間や実行回数の壁が厳しかったため、PHPへ移植したものとなります

## ドキュメント

[ドキュメント一覧](docs/README.md)を仕様・設計・セットアップ・運用・開発のカテゴリに分けています。

機能・更新方針・保持期間・認証と、現行実装との差異は[仕様書](docs/仕様/仕様書.md)を参照してください。

## セットアップ

導入順序、事前準備、共通設定、初期データ、完了確認は[セットアップガイド](docs/セットアップ/01-セットアップ.md)を参照してください。

- [02-サーバー構築手順-Docker版](docs/セットアップ/02-サーバー構築手順-Docker版.md)：Docker Composeを使う配置
- [02-サーバー構築手順-直接インストール版](docs/セットアップ/02-サーバー構築手順-直接インストール版.md)：LinuxのNginx・PHP-FPM・MariaDBを直接使う配置
- [外部サービス認証・Webhook設定](docs/セットアップ/03-外部サービス認証・Webhook設定.md)：取得済み認証情報の設定と確認（サービス側の登録・画面操作は対象外）

## ログの保存

アプリケーションのログは`LOG_LEVEL`で出力レベル、`LOG_FILE`で保存先を指定します。`LOG_FILE`が未設定・空の場合は従来どおり`php://stderr`に出力します。レンタルサーバーで標準エラー出力を確認できない場合は`.env`にファイルを指定してください。

```dotenv
LOG_LEVEL=info
LOG_FILE=var/log/application.log
```

相対パスはプロジェクト直下を基準に解決するため、Webリクエストとcronの作業ディレクトリに依存しません。絶対パスも指定できます。ログ用ディレクトリを作成し、PHPとcronの実行ユーザーに書き込み権限を付与してください。公開ディレクトリの外に保存し、ローテーション・古いログの削除はサーバー側で管理してください。Docker Composeの環境変数変更後はPHPコンテナの再作成が必要です。

`LOG_FILE`はMonologのアプリケーションログ用です。PHP自体の警告・致命的エラーと`public/index.php`の`error_log()`は、PHPの`log_errors`・`error_log`設定に従います。レンタルサーバーのPHP設定画面、または対応している場合は`.user.ini`に次のように設定してください。

```ini
log_errors = On
display_errors = Off
error_log = /absolute/path/to/project/var/log/php-error.log
```

`error_log`は実際の書き込み可能な絶対パスに置き換えてください。`.env`に`LOG_FILE`を設定するだけではPHP自体のエラーログの保存先は変更されません。

## APIのアクセスキー

`.env.template`を参考に`.env`を用意し、`API_ACCESS_KEY`にアクセスキーを設定してください。Docker Composeの環境変数を変更した場合はPHPコンテナを再作成して反映します。

`/api/*`（および`/api`）はクエリパラメータ`key`による認証が必要です。

```text
GET /api/schedules?key=<API_ACCESS_KEY>
GET /api/agencies/<agencyId>/schedules?key=<API_ACCESS_KEY>
```

キーが未設定・空・不一致・配列形式の場合は、`404`と`{"error":"Not Found"}`を返します。認証はOPTIONSを含むすべてのHTTPメソッドに適用します。

`/api/webhooks/*`はこのキー認証の対象外です。各プラットフォームの既存の検証処理を使用します。

Cloudflare Pages Functionから生のAPIを呼び出す際に、Function側の環境変数に保存したキーをクエリへ付与する運用を想定しています。Functionでは受信した`key`をそのまま転送せず、保存したキーで上書きしてください。ブラウザー向けのURLにキーを付ける必要はありません。生のAPIのアクセスログではクエリを含むリクエストURLを記録することで監査できます。

API一覧は[docs/仕様/API一覧.md](docs/仕様/API一覧.md)、テスト方法は[docs/開発/テスト.md](docs/開発/テスト.md)を参照してください。

## YouTube動画の更新グループ

`youtube:platform-videos:update`は、グループ無指定なら従来どおり全件を更新します。
`--group=frequent`、`--group=normal`、`--group=slow`で対象を絞れます。

| グループ | 対象 |
| --- | --- |
| frequent | 未終了の配信で、配信中・開始予定不明・開始予定が現在から1時間以内（予定超過を含む） |
| normal | 未開始の配信で、開始予定が1時間超～24時間以内 |
| slow | 通常動画・終了済み配信・開始予定が24時間超の配信 |

Webhookの更新対象はグループにかかわらず取得します。間隔はcron側で設定し、次回更新日時は保存しません。
複数グループは`--group=frequent --group=normal`のように指定できます。
境界はコマンド実行時の現在時刻から判定します。

以下はfrequentを毎分、normalを15分ごと、slowを毎時更新する例です。
既存の排他ロックによる競合を避けるため、同時刻は1回の呼び出しにまとめます。
`/path/to/project`は実際の配置先に置き換えてください。

```cron
1-14,16-29,31-44,46-59 * * * * cd /path/to/project && docker compose exec -T php php bin/console youtube:platform-videos:update --group=frequent
15,30,45 * * * * cd /path/to/project && docker compose exec -T php php bin/console youtube:platform-videos:update --group=frequent --group=normal
0 * * * * cd /path/to/project && docker compose exec -T php php bin/console youtube:platform-videos:update --group=frequent --group=normal --group=slow
```

グループ更新を導入する場合、従来の全件更新との重複実行を避けてください。
`all:platform-videos:update`とRSS復旧コマンドは従来どおり全件更新を行います。
低頻度グループでは、予定の前倒し・削除・非公開化の検知が次の取得まで遅れる場合があります。

## Twitch Webhookの重複抑止

既存DBには`database/migrations/09_create_twitch_webhook_processed_messages.sql`を適用してから、受信処理を更新してください。既存ボリュームには初期化用SQLが自動適用されません。

成功済みMessage IDと元の成功応答をDBに保持します。同一IDの処理中は待機せずHTTP 503を返し、再送で再試行します。失敗した処理は成功済みにしません。

期限切れ記録は次の専用コマンドで削除します。

```powershell
docker compose exec -T php php bin/console twitch:webhook-messages:delete-expired
```

cronの登録例（配置先と頻度は運用に合わせて調整）：

```cron
*/10 * * * * cd /path/to/project && docker compose exec -T php php bin/console twitch:webhook-messages:delete-expired
```

保持期限は通知日時と過去側の受理時間から求め、期限ちょうどは削除しません。外部APIの成功と処理済み記録の保存は一体化できないため、保存前にプロセスが停止した場合は外部操作が再実行される可能性があります。

## サービス復旧後のYouTube RSS強制更新

停止中に受信できなかったWebhookを補うため、登録済みの全YouTubeチャンネルのRSSから動画IDを収集し、更新対象に保存したうえでYouTube Data APIによる通常の詳細更新を実行します。

```powershell
docker compose exec -T php php bin/console youtube:platform-videos:rss-fetch
```

通常の動画更新と同じジョブロックを使用します。RSS取得に失敗したチャンネルがあっても残りの処理を続けます。ロックを取得できない場合、RSSの取得・登録または詳細APIの取得に失敗した場合は終了コード1を返します。失敗時はログを確認して再実行してください。詳細取得に失敗した更新対象IDは保持されます。

RSSに掲載された動画だけが新規発見の対象です。長期間の停止やRSSに載らない限定公開・非公開動画など、すべての取りこぼしを復元できる仕組みではありません。既知の動画IDは既存の更新対象登録手段で補完してください。Webhook購読の更新は従来のコマンドで別途実施します。
## マスター用SQLの再生成

Python 3.10以上と`openpyxl`を用意し、`resources/masterdata/masterdata.xlsx`の編集後に実行します。

```powershell
.\tools\build-masterdata-sql.bat
```

`database/seeds/masterdata.sql`を再生成します。DBへの反映手順と依存パッケージの導入は[手動実行手順](docs/運用/手動実行.md)を参照してください。
