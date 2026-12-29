<?php

/*
 * レンタルサーバー向けの転送用エントリーポイント
 *
 * 本体の入口は backend/public/index.phpのため、
 * publish/direct/ の public_html/ と backend/ を並べて置く前提で、そこへ処理を渡す
 * ドキュメントルートの位置が違うときは、下の require のパスだけを直すこと
 */

declare(strict_types=1);

require __DIR__ . '/../backend/public/index.php';
