# API一覧

本書は既存のAPI文書を整理し、実装から確認した入出力を補足したものである。「現行実装」と記載した動作は観察結果である。機能全体と実装との差異は[仕様書](仕様書.md)を参照する。

## APIキー認証

`/api`と`/api/*`は、環境変数`API_ACCESS_KEY`と一致するリクエストボディの`key`（`application/x-www-form-urlencoded`）が必要となる。クエリの`key`は認証に使用しない。`/api/webhooks/*`は対象外とし、各サービスの検証を使用する。`/api/webhooks`や似た名前のパスへ例外を拡張しない。

```text
POST /api/schedules
POST /api/agencies/{agencyId}/schedules
Content-Type: application/x-www-form-urlencoded

key=<API_ACCESS_KEY>
```

設定値が未設定・空、受信キーが未指定・空・不一致・配列形式の場合は、`404`と`{"error":"Not Found"}`を返す。OPTIONSを含む全HTTPメソッドで、コントローラー実行・405応答・CORSプリフライト応答より先に判定する。プリフライトにはボディが無いため常に認証失敗となり、ブラウザーから直接呼び出す用途には対応しない。

### 設定と運用上の注意

- `.env.template`を参考に`.env`を用意し、`API_ACCESS_KEY`を設定する。Docker Composeの環境変数を変更した場合はPHPコンテナを再作成して反映する。
- Cloudflare Pages Functionから生のAPIを呼び出す際に、Function側の環境変数に保存したキーをPOSTのボディへ付与する運用を想定する。
- Functionでは受信した`key`をそのまま転送せず、保存したキーで上書きする。ブラウザー向けのURLにキーを付ける必要はない。
- キーはボディで送るため、アクセスログに記録されるリクエストURLにはキーが含まれない。

## エンドポイント

| メソッド | パス | 用途 | APIキー |
| --- | --- | --- | --- |
| POST | `/api/schedules` | 全体の動画・配信スケジュール | 必須 |
| POST | `/api/agencies/{agencyId}/schedules` | 指定事務所の所属タレントのスケジュール | 必須 |
| GET | `/api/webhooks/youtube` | YouTube WebSubの購読検証 | 対象外 |
| POST | `/api/webhooks/youtube` | YouTubeの動画公開・待機所作成等の通知 | 対象外 |
| POST | `/api/webhooks/twitch` | Twitch EventSubの購読検証・配信開始終了・購読解除通知 | 対象外 |
| POST | `/api/webhooks/twitcasting` | TwitCastingの配信開始・終了通知 | 対象外 |

## スケジュールのリクエストとレスポンス

`agencyId`は事務所IDの文字列。期間・ページング等の追加パラメータは現在定義されていない。現行実装は該当データがない場合や存在しない事務所IDに対しても`200`と空配列を返す。

正常応答は`200`、`Content-Type: application/json; charset=utf-8`。以下は構造の例であり、実在のデータではない。

```json
{
  "updated_at": "2026-01-01T03:00:00Z",
  "all_schedules": [
    {
      "platform": "youtube",
      "streamer_name": "配信者名",
      "streamer_icon": "https://example.com/icon.jpg",
      "color": null,
      "agency": "agency-example",
      "video_id": "example-video-id",
      "title": "配信タイトル",
      "thumbnail": "https://example.com/thumbnail.jpg",
      "status": "upcoming",
      "start_time_iso": null,
      "published_at_iso": "2026-01-01T00:00:00Z",
      "display_time_iso": "2026-01-01T12:00:00Z",
      "url": "https://www.youtube.com/watch?v=example-video-id",
      "restrictions": []
    }
  ]
}
```

| 項目 | 現行実装の型 | 内容 |
| --- | --- | --- |
| `updated_at` | string | UTCのレスポンス生成日時。収集の最終成功日時ではない |
| `all_schedules` | array | スケジュールの配列。該当なしは`[]` |
| `platform` | string | `youtube` / `twitcasting` / `twitch` |
| `streamer_name` | string | タレントの表示名 |
| `streamer_icon` | stringまたはnull | その動画・配信のサービスでの配信者のアイコンURL。未取得なら`null` |
| `color` | stringまたはnull | タレントのカラーコード |
| `agency` | string | 事務所ID。全体APIでは所属関係がない場合`independent` |
| `video_id` | string | 動画・配信ID。サービスをまたいだ単独の一意キーではない |
| `title` | string | 動画・配信タイトル |
| `thumbnail` | string | サムネイルURL。TwitCastingの両サイズがない場合は空文字列 |
| `status` | string | `video` / `upcoming` / `live` / `archived` |
| `start_time_iso` | stringまたはnull | 実開始相当の日時 |
| `published_at_iso` | stringまたはnull | 公開相当の日時 |
| `display_time_iso` | string | 表示・並び順に用いる日時。現行SQLはNULLの行を返さない |
| `url` | string | 視聴先URL |
| `restrictions` | array | 視聴制限の一覧。制限がなければ`[]` |

`restrictions`の値は次のとおりとする。両方に該当する場合は`["membership", "password"]`の順で返す。

| 元データ | 値 |
| --- | --- |
| TwitCastingのメンバーシップ限定（`is_membership`が1） | `"membership"` |
| TwitCastingの合言葉（`is_protected`が1） | `"password"` |
| YouTube・Twitch | 常に`[]`。YouTubeの公開設定（`privacy_status`）は含めない |

日時の表現はUTCの`YYYY-MM-DDTHH:mm:ssZ`。返却順は現行実装では`display_time_iso`の降順。同時刻の順序は指定されていない。

### 現行実装のサービス別変換

| 元データ | status | 開始日時 | 公開日時 | 表示日時 |
| --- | --- | --- | --- | --- |
| YouTube通常動画 | `video` | 実開始（通常はnull） | 公開 | 実開始→予定開始→公開の順で存在する日時 |
| YouTube配信 | 実終了あり: `archived`、実開始あり: `live`、それ以外: `upcoming` | 実開始 | 公開 | 実開始→予定開始→公開の順で存在する日時 |
| TwitCasting | 配信中: `live`、それ以外: `archived` | 作成 | 作成 | 作成 |
| Twitch配信 | 終了未記録: `live`、それ以外: `archived` | 開始 | 開始 | 開始 |
| Twitch動画 | 動画種別にかかわらず`archived` | 作成 | 公開 | 作成 |

現行実装ではTwitch配信に対応する動画が存在すると配信側の行を除外し、動画側の行を返す。配信側のURLはチャンネル、動画側は動画のURLとする。全体APIでは複数事務所の所属関係があると所属ごとに行が返る。事務所別APIは所属関係によって絞り込み、`independent`を特別な検索条件にはしていない。

### 期間

仕様は「日本時間の前日午前0時～7日後午前0時の範囲を表示日時で判定し、配信中は期間外も返す」とする。実装も表示日時で範囲を判定する。

## YouTube Webhook

### GET購読検証

現行実装が受け取るパラメータは`hub.mode`、`hub.topic`、`hub.challenge`、`hub.lease_seconds`、任意の`hub.verify_token`。PHPのクエリ解析後はそれぞれ`hub_mode`、`hub_topic`、`hub_challenge`、`hub_lease_seconds`、`hub_verify_token`として扱う。

- `mode`は`subscribe`。`topic`はHTTPSの`www.youtube.com`、パスは`/feeds/videos.xml`または`/xml/feeds/videos.xml`で、空でない`channel_id`を持つ。
- 必須パラメータは文字列、リース期間は正の数字列とする。確定仕様では1～864000秒（10日）を許可し、超過はHTTP 400とする。実装もこの上限を検証する。
- トークンは設定側と受信側の有無・一致を確認する。双方にない場合は照合しない。
- 成功時は購読期限を保存し、`200`でchallengeの文字列を返す。
- 現行の応答はパラメータ不足・不正リースが`400`、トークン不一致が`403`、未対応mode・不正topicが`404`。

### POST通知

本文はAtom XML、署名ヘッダーは`X-Hub-Signature`。現行実装はSecretを使った生の本文のHMAC-SHA1を`sha1=`接頭辞付きで比較する。Secretと署名ヘッダーが片方だけなら`403`、双方になければ署名照合を行わない。公開運用の設定は[外部サービス認証・Webhook設定](../セットアップ/03-外部サービス認証・Webhook設定.md)を参照する。

通知から`yt:videoId`と`updated`を読み、更新対象へ保存する。詳細取得は後続の更新処理で行う。現行の正常応答は本文なしの`200`。空本文・解析できないXMLは`400`、署名不一致は`403`。不正な日時のentryは除外し、正常なentryの保存を続ける。XML解析後はlibxmlの内部エラー処理設定を復元する。

## Twitch Webhook

本文はJSON。現行実装は次のヘッダーを使用する。

- `Twitch-Eventsub-Message-Id`
- `Twitch-Eventsub-Message-Timestamp`
- `Twitch-Eventsub-Message-Type`
- `Twitch-Eventsub-Message-Signature`

署名はmessage ID、timestamp、生の本文を連結してHMAC-SHA256を計算し、`sha256=`接頭辞付きで比較する。

| Message-Type | 現行の正常処理 | 正常応答 |
| --- | --- | --- |
| `webhook_callback_verification` | 購読情報を保存してchallengeを返す | `200`、文字列本文 |
| `notification` | `stream.online`は詳細APIの対応配信を保存、`stream.offline`は受信イベントのIDが文字列なら終了を記録 | `204`、本文なし |
| `revocation` | 該当購読を削除して再登録する | `204`、本文なし |

空本文・署名情報不足・メッセージ種別不足・不正JSON・型不正は`400`、署名不一致は`403`。形式正常・署名正常の未対応通知は副作用なしの`204`とする。日時・再送に関する実装との差異は[仕様書](仕様書.md#12-仕様と現行実装の差異)を参照する。正常応答を返したことだけで常にデータが変更されたとは限らない。

確定仕様では、形式・型不正は`400`、署名不正は`403`とする。署名照合が可能なら署名検証を優先し、照合に必要な構造自体が不正なら`400`とする。署名正常・形式正常の未対応メッセージ種別・イベント種別は`204`とし、更新や外部通信を行わず無視する。

成功済みMessage IDは通知日時が受理可能な期間を通して保持する。同一IDの再送には元の成功応答（購読検証は`200`とchallenge、通常通知・revocationは`204`）を返し、副作用を再実行しない。未成功の処理は再試行可能とする。

日時受理条件は、過去側・未来側の許容時間をコード内の独立した定数で管理し、各初期値を10分（600秒）とする。環境変数では公開しない。それぞれの許容時間を超える通知は`403`で拒否し、境界ちょうどは許容する。日時形式が不正なら`400`、許容範囲外なら`403`を保存処理より前に返す。成功済みMessage IDと元の成功応答をDBに保存する。同一IDの処理中は待機せず`503`を返し、再送で再試行する。失敗時は成功済みとして記録しない。

## TwitCasting Webhook

本文はJSON。現行実装は本文の`signature`と設定の`TWITCASTING_WEBHOOK_SIGNATURE`の有無・一致を確認する。片方だけ存在する場合や不一致は`403`。双方にない場合は照合しない。`movie`が存在すればムービー情報を組み立てて保存する。

現行の正常応答は本文なしの`200`。空本文は`400`。不正JSON・movieの型不正は`400`とし、保存しない。署名照合に必要な最小限のJSON解析を行った後は署名検証を優先する。

POST通知の検証順序と、署名正常・形式正常の未対応メッセージ種別・イベント種別を`204`で無視する方針は、サービス共通で[仕様書](仕様書.md)のWebhook検証に従う。

## 共通のHTTP応答とCORS

以下は通常APIの認証要件と、現在のRouter・HTTP入口・CORSの観察結果である。

| 条件 | 応答 |
| --- | --- |
| APIキー認証失敗 | `404`、`{"error":"Not Found"}` |
| 未定義パス | `404`、`{"error":"Not Found"}` |
| 認証通過後、既知パスの未対応メソッド | `405`、`{"error":"Method Not Allowed"}`、`Allow`ヘッダー |
| HTTP入口まで伝播した未処理例外 | `500`、`{"error":"Internal Server Error"}` |
| API配下へのOPTIONS（プリフライト） | ボディにキーが無いため`404`、`{"error":"Not Found"}` |

現行Routerは末尾スラッシュを許容する。`CORS_ALLOWED_ORIGINS`はカンマ区切りのOrigin一覧で、許可Originに`Access-Control-Allow-Origin`と`Vary: Origin`を付ける。プリフライト応答の定義は`POST, OPTIONS`、許可ヘッダー`Content-Type, Authorization`、Max-Age `86400`だが、認証が先に失敗するため現行では返らない。APIキーの認証場所はリクエストボディの`key`である。

未許可OriginにCORS許可ヘッダーは付かないが、CORSをAPIキー認証の代わりにはしない。現行実装は未許可Originだけを理由に通常POSTの処理を拒否しない。

実装の照合先は`config/routes`、`public/index.php`、`src/Http`、`src/Infrastructure/Persistence/ScheduleQueryService.php`、`src/Application/PlatformWebhookSubscription`。
