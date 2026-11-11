ALTER TABLE platform_webhook_subscriptions
	ADD COLUMN event_type VARCHAR(255)
		CHARACTER SET utf8mb4
		COLLATE utf8mb4_bin
		NOT NULL DEFAULT ''
		AFTER platform_user_id,
	DROP PRIMARY KEY,
	ADD PRIMARY KEY (platform_id, platform_user_id, event_type);

-- 既存のユーザー単位の購読情報を、登録済みの開始・終了イベントへ分離する。
INSERT INTO platform_webhook_subscriptions (
	platform_id,
	platform_user_id,
	event_type,
	lease_expires_at
)
SELECT
	subscription.platform_id,
	subscription.platform_user_id,
	CASE subscription.platform_id
		WHEN 2 THEN 'liveend'
		WHEN 3 THEN 'stream.offline'
	END,
	subscription.lease_expires_at
FROM platform_webhook_subscriptions AS subscription
WHERE subscription.platform_id IN (2, 3)
	AND subscription.event_type = '';

UPDATE platform_webhook_subscriptions
SET event_type = CASE platform_id
	WHEN 2 THEN 'livestart'
	WHEN 3 THEN 'stream.online'
END
WHERE platform_id IN (2, 3)
	AND event_type = '';
