# 外部サービス認証・Webhook設定

取得済みの認証情報をLiveStreamDbに設定し、外部APIとWebhookの動作を確認する手順。サービス側のアプリ登録方法、認証情報の取得操作、管理画面のUIは扱わない。

本書は現在の[DI定義](../../config/dependencies.php)、[設定テンプレート](../../.env.template)、各クライアント・受信処理に基づく。サーバーの配置、DB初期化、HTTPS、cronは、配置方式に合わせて[02-Docker版](02-サーバー構築手順-Docker版.md)または[02-直接インストール版](02-サーバー構築手順-直接インストール版.md)、個別コマンドは[手動実行](../運用/手動実行.md)を参照する。

## 認証情報の区別

| 種類 | 用途 | 現在の設定方法 |
| --- | --- | --- |
| YouTube Data APIキー | 動画・チャンネル情報の取得 | `YOUTUBE_DATA_API_KEY` |
| TwitCasting Client ID／Secret | API・Webhook購読APIの認証 | `TWITCASTING_CLIENT_ID`／`TWITCASTING_CLIENT_SECRET` |
| Twitch Client ID／Secret | アプリアクセストークンの取得 | `TWITCH_CLIENT_ID`／`TWITCH_CLIENT_SECRET` |
| Webhookの秘密値 | 通知・購読検証 | プラットフォームごとの設定。下記参照 |
| 本アプリのAPIアクセスキー | スケジュールAPIの利用者認証 | `API_ACCESS_KEY`。外部サービスの認証情報とは別 |

現在のDIでは、取得済みのOAuthアクセストークン・リフレッシュトークンを直接指定する環境変数はない。TwitCastingのProviderにBearer認証用の生成メソッドはあるが、標準のDIはClient ID／Secretを使う。独自の環境変数を追加しても認証方式は切り替わらない。

## 共通の設定・反映方法

1. プロジェクト直下の`.env`を準備し、利用するサービスの値を設定する。既存ファイルをテンプレートで上書きしない。
2. Client IDとSecretは同じアプリの組み合わせを設定する。例示の`<...>`は実際の値に置き換える。
3. PHPとCLIの実行ユーザーが`.env`を読めるようにし、公開領域・Git・作業ログへ秘密値を出さない。
4. 設定を反映してから個別コマンドを実行し、終了コード、ログ、DBの結果を確認する。

`.env`の構文・環境変数の優先順位は[bootstrap/environment.php](../../bootstrap/environment.php)が正本。プロセス環境の値は空文字も含めて`.env`より優先される。値の変数展開は行わない。

- Linuxへ直接配置する場合：次回のCLI実行で読み直される。FPMのプロセス環境や稼働中の処理に古い値を残さないよう、構築手順に従ってFPMを再起動する。
- Docker Composeの場合：ComposeがPHPコンテナへ渡す値もあるため、`.env`変更後に`docker compose up -d --force-recreate php`を実行する。既存ジョブの処理終了を待ち、再作成中のリクエスト停止を考慮する。

以下のコマンドは、Linuxサーバーのプロジェクト直下で、アプリの実行ユーザーとして実行する。`php`は対応バージョンのCLIを指す。Dockerの場合は`php bin/console ...`を`docker compose exec -T php php bin/console ...`に読み替える。これらは実際のAPI呼び出し・DB更新を伴う。

## YouTube

### 設定値

| 環境変数 | 必須・任意／用途 |
| --- | --- |
| `YOUTUBE_DATA_API_KEY` | Data APIを使う情報更新で必須。キー文字列をそのまま設定 |
| `YOUTUBE_WEBSUB_HUB_URL` | 購読処理で必須。本番で利用するYouTube対応WebSub HubのURL |
| `YOUTUBE_WEBHOOK_CALLBACK_URL` | Webhook関連処理で必須。公開HTTPS URL |
| `YOUTUBE_WEBHOOK_LEASE_SECONDS` | 必須。要求する購読期間（秒）。正の整数。テンプレートは`864000` |
| `YOUTUBE_WEBHOOK_RENEW_BEFORE_SECONDS` | 必須。期限前の更新猶予（秒）。0以上の整数。テンプレートは`86400` |
| `YOUTUBE_WEBHOOK_VERIFY_TOKEN` | 実装上は任意。GETの購読検証用トークン |
| `YOUTUBE_WEBHOOK_SECRET` | 実装上は任意。POST通知のHMAC署名検証用秘密値 |

```dotenv
YOUTUBE_DATA_API_KEY=<取得済みのAPIキー>
YOUTUBE_WEBSUB_HUB_URL=<本番用WebSub Hub URL>
YOUTUBE_WEBHOOK_CALLBACK_URL=https://streams.example.com/api/webhooks/youtube
YOUTUBE_WEBHOOK_LEASE_SECONDS=864000
YOUTUBE_WEBHOOK_RENEW_BEFORE_SECONDS=86400
YOUTUBE_WEBHOOK_VERIFY_TOKEN=<購読検証用トークン>
YOUTUBE_WEBHOOK_SECRET=<通知署名用の秘密値>
```

テンプレートのHub URLは開発用の`host.docker.internal`なので、本番用へ変更する。購読期間と更新猶予は上記テンプレート値を基準にし、実際の購読期限と定期ジョブの頻度を確認する。

`864000`秒は10日だが、希望期間とHubが決定する実際の期間は区別する。本アプリの仕様では、受信する期間は1～864000秒を許可し、超過は400で拒否する。現行実装には上限検証がない。この10日はWebSub共通の規定ではなく、Google Hub開発者の過去の説明と既存設定を踏まえて採用した本アプリの上限である。調査根拠は[仕様書のWebhook検証](../仕様/仕様書.md#92-webhook検証)を参照する。

現在のData APIクライアントはAPIキー方式であり、ユーザーOAuthのスコープを設定する項目はない。サービス側で付けたキーのAPI・接続元制限が、サーバーからのYouTube Data API呼び出しを許可している必要がある。

VERIFY_TOKENとSECRETは用途が異なる。購読要求時にアプリからHubへ送信される値であり、Data APIキーやOAuth Secretを流用する設定ではない。公開運用では検証用の値を設定し、購読先と一致させる。

受信処理は設定と受信側の検証情報の有無・一致を確認する。SECRETと署名ヘッダーが両方ない場合は署名照合を行わない。VERIFY_TOKENも双方にない場合はトークン照合を行わない。任意という記載は現在の実装上の扱いを示す。

### 確認

```sh
php bin/console youtube:platform-users:update
php bin/console youtube:webhook-subscriptions:update
php bin/console youtube:platform-videos:rss-fetch
php bin/console youtube:platform-videos:update
```

各処理の成功を確認してから次へ進む。GETの購読検証とPOST通知は同じcallbackパスを使用する。Hubの購読検証が成功し、通知から`platform_video_update_targets`に対象動画が登録され、その後の更新で取得されることを確認する。RSSに掲載されていない過去動画の全件取得は保証しない。

## TwitCasting

### 設定値

| 環境変数 | 必須・任意／用途 |
| --- | --- |
| `TWITCASTING_CLIENT_ID` | API・購読処理で必須 |
| `TWITCASTING_CLIENT_SECRET` | API・購読処理で必須 |
| `TWITCASTING_WEBHOOK_API_BASE_URL` | 任意。未設定・空の場合は`https://apiv2.twitcasting.tv` |
| `TWITCASTING_WEBHOOK_SIGNATURE` | 実装上は任意。受信JSONの`signature`と照合する値 |

```dotenv
TWITCASTING_CLIENT_ID=<取得済みのClient ID>
TWITCASTING_CLIENT_SECRET=<取得済みのClient Secret>
TWITCASTING_WEBHOOK_API_BASE_URL=https://apiv2.twitcasting.tv
TWITCASTING_WEBHOOK_SIGNATURE=<通知元と共有する署名値>
```

現在のDIはID／SecretをBasic認証に使用する。ユーザーOAuthのスコープ、アクセストークンの有効期限・更新を設定する項目はない。必要なAPIとWebhook購読操作を実行できる認証情報を用意する。

通知先は`https://streams.example.com/api/webhooks/twitcasting`。現在のアプリにはTwitCastingのcallback URLを指定する環境変数はなく、購読API呼び出しにもcallback URLを渡していない。通知元で設定済みの宛先がこのURLに一致していることを前提とする。

SIGNATUREはClient Secretとは別の値。現在の受信処理はJSONの`signature`フィールドを設定値と比較し、YouTubeやTwitchのようなリクエスト本文のHMACを計算する方式ではない。片方だけに値がある場合や値が異なる場合は拒否し、双方にない場合は照合を行わない。公開運用では通知元と一致する値を設定する。

### 確認

```sh
php bin/console twitcasting:platform-users:update
php bin/console twitcasting:webhook-subscriptions:update
php bin/console twitcasting:platform-videos:update
```

各処理の成功後、実際の通知が対象パスに到達し、署名照合・動画情報の更新が成功することを確認する。既存購読をサーバーからDBへ取り込む場合は`twitcasting:webhook-subscriptions:sync`を使う。同期はAPI上の購読登録や宛先変更を行わない。

## Twitch

### 設定値

| 環境変数 | 必須・任意／用途 |
| --- | --- |
| `TWITCH_CLIENT_ID` | API・購読処理で必須 |
| `TWITCH_CLIENT_SECRET` | API・購読処理で必須 |
| `TWITCH_EVENTSUB_CALLBACK_URL` | Webhook関連処理で必須。HTTPS URL |
| `TWITCH_EVENTSUB_SECRET` | Webhook関連処理で必須。実装では印字可能なASCII 10～100文字 |

```dotenv
TWITCH_CLIENT_ID=<取得済みのClient ID>
TWITCH_CLIENT_SECRET=<取得済みのClient Secret>
TWITCH_EVENTSUB_CALLBACK_URL=https://streams.example.com/api/webhooks/twitch
TWITCH_EVENTSUB_SECRET=<通知署名用のランダムな秘密値>
```

現在の実装は`client_credentials`でアプリアクセストークンを自動取得し、Bearer認証に使用する。取得したトークンはProviderのメモリーに保持し、取得時の`expires_in`に基づいて期限後に再取得する。プロセス間での永続保存はなく、ユーザーアクセストークンやリフレッシュトークンを設定する運用ではない。

トークン要求で`scope`は送信せず、スコープを指定する環境変数もない。現在の購読対象は配信開始・終了のEventSub。新しいイベントを追加する場合に必要となる権限まで、本書の設定で対応できるとは限らない。

EVENTSUB_SECRETはClient Secretと別に用意する値で、購読要求に含め、受信時のHMAC照合に使用する。callback URLは通知元から直接到達可能にする。リバースプロキシ等で本文・署名ヘッダーを削除・改変しない。

### 確認

```sh
php bin/console twitch:platform-users:update
php bin/console twitch:webhook-subscriptions:update
php bin/console twitch:platform-streams:update
php bin/console twitch:platform-videos:update
```

各処理の成功後、署名付きのcallback検証が通り、配信開始・終了通知でデータが更新されることを確認する。`twitch:webhook-subscriptions:sync`は設定したcallback URLに一致する有効・検証待ち購読をDBに同期する。購読更新コマンドの終了だけで通知受信まで成功したと判断しない。

## Webhookと本アプリのAPI認証

`/api`と`/api/*`は`API_ACCESS_KEY`と一致するPOSTボディの`key`で認証する。`/api/webhooks/*`はこのAPIキー認証の対象外で、各サービスの検証を使う。callback URLに本アプリのAPIキーを追加する必要はない。

キーの未設定・空・不一致・配列指定は`404`と`{"error":"Not Found"}`になる。APIキーの確認とWebhookの署名確認は別々に行う。詳細は[API一覧](../仕様/API一覧.md)を参照する。

## 変更・失効時の対応

| 対象 | 対応 |
| --- | --- |
| APIキー・Client ID／Secret | 新しい組み合わせを`.env`に反映し、個別の情報更新で認証成功を確認する |
| Twitchのトークン取得失敗 | ID／Secret、外向きHTTPS、失効・制限を確認。現在の実装はAPIの401を契機とするトークン無効化・自動再試行を行わない |
| Webhookの秘密値 | 既存購読は古い値で通知し得る。受信側と購読側の変更を同じ保守作業で行い、新しい通知の検証を確認する |
| callback URL | 新URLの公開・検証が可能な状態を作り、購読先を更新。旧URLの購読が残っていないか確認する |
| YouTube購読期限 | テンプレートの更新猶予に間に合う頻度で購読更新を実行し、実際の期限・失敗ログを確認する |

署名値やcallback URLを変更しても、既存購読へ直ちに反映されるとは限らない。YouTube・Twitchは必要に応じて[手動実行](../運用/手動実行.md)の`force-update`を使い、終了結果と通知受信を確認する。TwitCastingの通知先・署名値は本アプリの購読APIから変更する構成ではないため、通知元の設定との一致を別途確認する。購読の解除・再作成を行う際は、変更中の通知取りこぼしを考慮し、復旧後に情報更新を実行する。

秘密値の漏えい時は発行元での失効・再発行と本アプリへの反映を行う。実際の認証情報・受信署名・トークンレスポンスを問い合わせやIssueに貼らない。記録するのは対象サービス、実行時刻、コマンド名、終了コード、秘密値を除いたエラー情報とする。

## 確認できない場合

- 認証エラー：ID／Secretの組み合わせ、空値、プロセス環境による上書き、APIの利用制限を確認する。
- 通知が来ない：公開DNS、HTTPS、callback URL、購読状態、リバースプロキシとアクセスログを確認する。
- 署名エラー：登録時と受信時の秘密値、通知本文・ヘッダーの改変、設定反映漏れを確認する。署名検証を外して回避しない。
- 更新対象がない：マスターデータ、`platform_users`、購読対象を確認する。空の対象でのコマンド成功は認証の確認にならない。
- 一部サービスのみ使う：`all:*`ではなく設定済みサービスの個別コマンドを使う。

本書の作成では外部サービスへの実通信・購読登録は実施していない。実際の認証情報を設定した環境で上記の確認を行う。
