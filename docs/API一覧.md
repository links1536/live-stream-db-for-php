
## talents / 配信者情報
- GET /api/talents<br>
配信者の情報をすべて取得する

- GET /api/talents/{id}<br>
指定したIDの配信者の情報を取得する

```
{
	"talents": [
		{
			"id": "sample-talent",
			"name": "配信者名",
			"colorCode": "#FFFFFF",
			"agencies": [
				"sample-agency"
			],
			"platformDisplayIds": [
				{
					"platform": "YouTube",
					"displayId": "@youtube-account"
				}
			]
		}
	]
}
```

## agencies / 事務所情報
- GET /api/agencies<br>
事務所の情報をすべて取得する

- GET /api/agencies/{id}<br>
指定したIDの事務所の情報を取得する

```
{
	"agencies": [
		{
			"id": "sample-agency",
			"name": "事務所名",
			"talents": [
				"sample-talent"
			]
		}
	]
}
```

## platform-users / 配信プラットフォームのユーザー情報
- GET /api/platform-users<br>
すべての動画配信プラットフォームのユーザー情報を取得する

- GET /api/platform-users/{platform}/{platformUserId}<br>
指定した動画配信プラットフォームの指定したユーザー情報を取得する

```
{
	"platformUsers": [
		{
			"platform": "YouTube",
			"platformUserId": "UC...から始まるチャンネルID",
			"talentId": "sample-talent",
			"displayId": "@youtube-account",
			"name": "チャンネル名",
			"iconUrl": "チャンネルアイコンURL"
		},
		{
			"platform": "TwitCasting",
			"platformUserId": "数字の生ID",
			"talentId": "sample-talent",
			"displayId": "Xアカウントもしくはc:から始まる文字列",
			"name": "ツイキャス表示名",
			"iconUrl": "ユーザーアイコンURL"
		},
		{
			"platform": "Twitch",
			"platformUserId": "数字の生ID",
			"talentId": "sample-talent",
			"displayId": "sample-talent",
			"name": "Twitch表示名",
			"iconUrl": "ユーザーアイコンURL"
		}
	]
}
```

## platform-videos / 配信プラットフォームの動画情報
- GET /api/platform-videos<br>
すべての動画配信プラットフォームの動画・配信情報を取得する

- GET /api/platform-videos/{platform}/{videoId}<br>
指定した動画配信プラットフォームの動画・配信情報を取得する

```
{
	"platformVideos": [
		{
			"platform": "プラットフォーム名",
			"videoId": "プラットフォーム内の動画ID",
			"platformUserId": "プラットフォーム内の内部ユーザーID",
			"title": "動画タイトル",
			"thumbnailUrl": "動画サムネイルのURL",
			"privacyStatus": "動画の公開状況",
			"publishedAt": "公開日時",
			"scheduledStartAt": "開始予定日時",
			"actualStartAt": "実際に開始した日時",
			"actualEndAt": "配信が終了した日時"
		}
	]
}

```

### PrivacyStatus
- Public<br>
一般的な公開状態

- MembershipOnly<br>
メンバーシップ限定配信

- PassPhrase<br>
合言葉配信(ツイキャス想定)

- Unlisted<br>
限定公開配信

- Private<br>
完全非公開

## 各プラットフォームのWebhook用エンドポイント
- GET /webhooks/youtube<br>
YouTube用。登録検証処理用エンドポイント

- POST /webhooks/youtube<br>
YouTube用。実際に動画を公開・配信の待機所作成などを行った際の通知を受け付ける

- POST /webhooks/twitch<br>
Twitch用。配信の開始・終了を受け付ける

- POST /webhooks/twitcasting<br>
ツイキャス用。配信の開始・終了を受け付ける

