
## API 認証

`/api/webhooks/*` を除く `/api/*` には、`API_ACCESS_KEY` と一致するクエリパラメータ `key` が必要です<br>
（例：`/api/schedules?key=<API_ACCESS_KEY>`）

キーが未設定・空・不正の場合は `404 Not Found` を返します。設定と Pages Function 経由の運用は [README](../README.md) を参照してください。

## schedules / 配信・動画投稿スケジュール
- GET /api/schedules<br>
すべての動画配信プラットフォームの動画・配信情報の配信および動画投稿の情報を取得する

- GET /api/agencies/{agencyId}/schedules<br>
特定の事務所所属タレントの、すべての動画配信プラットフォームの動画・配信情報の配信および動画投稿の情報を取得する

```
{
	"updated_at": "レスポンス生成日時",
	"all_schedules": [
		{
			"platform": "プラットフォーム名",
			"streamer_name": "配信者名",
			"color": "配信者のカラーコード",
			"agency": "所属事務所ID",
			"video_id": "プラットフォーム内の動画・配信ID",
			"title": "動画・配信タイトル",
			"thumbnail": "動画・配信サムネイルのURL",
			"status": "動画・配信の状態",
			"start_time_iso": "実際に開始した日時",
			"published_at_iso": "公開日時",
			"display_time_iso": "表示・並び順に使用する日時",
			"url": "動画・配信のURL"
		}
	]
}
```


## 各プラットフォームのWebhook用エンドポイント
- GET /api/webhooks/youtube<br>
YouTube用。登録検証処理用エンドポイント

- POST /api/webhooks/youtube<br>
YouTube用。実際に動画を公開・配信の待機所作成などを行った際の通知を受け付ける

- POST /api/webhooks/twitch<br>
Twitch用。配信の開始・終了を受け付ける

- POST /api/webhooks/twitcasting<br>
ツイキャス用。配信の開始・終了を受け付ける

