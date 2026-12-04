<?php
/**
 * LLMO（LLM最適化）・AIクローラー対応・geoタグ
 * - llms.txt / llms-full.txt 動的エンドポイント
 * - robots.txt AIクローラールール
 * - AI 向け meta タグ・geo タグ
 * - AIOSEO スキーマ拡張（speakable / mainEntity / パンくず @id）
 */

// ─── llms.txt エンドポイント ─────────────────────────────

add_action( 'init', 'sc_llms_txt_rewrite' );

function sc_llms_txt_rewrite(): void {
	// nginx がトレイリングスラッシュを付与するケースに対応
	add_rewrite_rule( '^llms\.txt/?$',      'index.php?sc_llms_txt=1',      'top' );
	add_rewrite_rule( '^llms-full\.txt/?$', 'index.php?sc_llms_full_txt=1', 'top' );
}

add_filter( 'query_vars', function( array $vars ): array {
	$vars[] = 'sc_llms_txt';
	$vars[] = 'sc_llms_full_txt';
	return $vars;
} );

// /llms.txt → /llms.txt/ のカノニカル 301 を抑止（AI クローラーは素の URL を取得するため）
add_filter( 'redirect_canonical', function( $redirect_url ) {
	if ( get_query_var( 'sc_llms_txt' ) || get_query_var( 'sc_llms_full_txt' ) ) return false;
	return $redirect_url;
} );

add_action( 'template_redirect', 'sc_llms_txt_output' );

function sc_llms_txt_output(): void {
	if ( get_query_var( 'sc_llms_txt' ) ) {
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=86400' );
		echo sc_get_llms_txt_content();
		exit;
	}

	if ( get_query_var( 'sc_llms_full_txt' ) ) {
		header( 'Content-Type: text/plain; charset=UTF-8' );
		// full版はサイズが大きいためキャッシュ時間を短めに
		header( 'Cache-Control: public, max-age=21600' );
		echo sc_get_llms_full_txt_content();
		exit;
	}
}

/**
 * AI 向けメタ要約を取得
 * 優先順: post_excerpt → post_content（先頭30語）
 */
function sc_ai_summary( int $post_id, int $words = 30 ): string {
	$post = get_post( $post_id );
	if ( ! $post ) return '';

	if ( $post->post_excerpt ) return trim( $post->post_excerpt );

	return wp_trim_words( wp_strip_all_tags( $post->post_content ), $words, '…' );
}

/**
 * サイト全体の AI 向け要約
 * 優先順: option sc_ai_summary → bloginfo description
 */
function sc_site_ai_summary(): string {
	$opt = (string) get_option( 'sc_ai_summary', '' );
	if ( $opt !== '' ) return $opt;
	return (string) get_bloginfo( 'description' );
}

function sc_get_llms_txt_content(): string {
	$url       = home_url( '/' );
	$site_name = get_bloginfo( 'name' );
	$tagline   = sc_site_ai_summary();

	$out  = "# {$site_name} — llms.txt\n\n";
	$out .= "> {$tagline}\n\n";

	// 引用ブロック直後の平文詳細（llms.txt仕様の「追加プロジェクト詳細」セクション）
	$out .= SC_ORG_NAME . "が運営する七間町商店街の公式Webサイト。";
	$out .= "静岡市葵区・七間町（〒" . SC_ADDRESS['postalCode'] . "）に位置し、「映画の町」として知られる歴史ある商店街エリアの情報ポータルです。";
	$out .= "観光客・住民・事業者の三者に向けて、お店・イベント・観光スポット・暮らし情報を発信しています。";
	$out .= "「和紙の記憶」をデザインコンセプトに、町の時間・記憶・人・風景をたどる回遊体験を提供します。\n\n";

	// ─── サイト詳細 ─────────────────────────────────────
	$out .= "## サイト詳細\n\n";
	$out .= "- **サイト名**: {$site_name}\n";
	$out .= '- **運営**: ' . SC_ORG_NAME . "\n";
	$out .= '- **所在地**: 〒' . SC_ADDRESS['postalCode'] . ' ' . SC_ADDRESS['addressRegion'] . SC_ADDRESS['addressLocality'] . SC_ADDRESS['streetAddress'] . "\n";
	$out .= "- **公式URL**: {$url}\n";
	$out .= "- **最寄り駅**: JR東海道新幹線・東海道本線「静岡駅」徒歩約10分\n";
	$out .= '- **座標**: ' . SC_GEO['latitude'] . ', ' . SC_GEO['longitude'] . "\n";
	$out .= "- **コンセプト**: 「和紙の記憶」── 映画の町として知られる歴史ある商店街。飲食・物販・文化が共存するエリア。\n";
	$out .= "- **キーワード**: 七間町, しちけんちょう, 静岡市葵区, 静岡商店街, 映画の町, 静岡観光, 地域ポータル\n\n";

	// ─── 固定ページ ─────────────────────────────────────
	$pages = get_pages( [
		'sort_column' => 'menu_order,post_title',
		'parent'      => 0,
		'post_status' => 'publish',
	] );
	if ( $pages ) {
		$out .= "## 主要ページ\n\n";
		foreach ( $pages as $page ) {
			$permalink = get_permalink( $page->ID );
			$title     = get_the_title( $page->ID );
			$summary   = sc_ai_summary( $page->ID, 30 );
			$line      = "- [{$title}]({$permalink})";
			if ( $summary ) {
				$line .= " — {$summary}";
			}
			$out .= $line . "\n";
		}
		$out .= "\n";
	}

	// ─── CPT 別最新コンテンツ ────────────────────────────
	$cpt_sections = [
		CPT_SHOP     => [ 'label' => 'お店',           'limit' => 10 ],
		CPT_EVENT    => [ 'label' => 'イベント',       'limit' => 10 ],
		CPT_SPOT     => [ 'label' => 'スポット',       'limit' => 10 ],
		CPT_COLUMN   => [ 'label' => 'コラム',         'limit' => 10 ],
		CPT_RESIDENT => [ 'label' => 'お隣さんの話',   'limit' => 5  ],
		CPT_LEARN    => [ 'label' => '学ぶ施設',       'limit' => 5  ],
		CPT_JOB      => [ 'label' => '求人',           'limit' => 5  ],
		CPT_PROPERTY => [ 'label' => '空き物件',       'limit' => 5  ],
		CPT_NEWS     => [ 'label' => 'インフォメーション', 'limit' => 10 ],
	];

	foreach ( $cpt_sections as $cpt => $conf ) {
		if ( ! post_type_exists( $cpt ) ) continue;

		$archive = get_post_type_archive_link( $cpt );
		$query   = new WP_Query( [
			'post_type'      => $cpt,
			'posts_per_page' => $conf['limit'],
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		] );

		if ( ! $query->have_posts() ) continue;

		$out .= "## {$conf['label']}";
		if ( $archive ) {
			$out .= " — [一覧]({$archive})";
		}
		$out .= "\n\n";

		foreach ( $query->posts as $p ) {
			$permalink = get_permalink( $p->ID );
			$title     = get_the_title( $p->ID );
			$summary   = sc_ai_summary( $p->ID, 25 );
			$line      = "- [{$title}]({$permalink})";
			if ( $summary ) {
				$line .= " — {$summary}";
			}
			$out .= $line . "\n";
		}
		$out .= "\n";

		wp_reset_postdata();
	}

	// ─── 地域情報 ───────────────────────────────────────
	$out .= "## 地域情報\n\n";
	$out .= "- **最寄り駅**: JR東海道新幹線・東海道本線「静岡駅」徒歩約10分\n";
	$out .= '- **緯度経度**: ' . SC_GEO['latitude'] . ', ' . SC_GEO['longitude'] . "\n";
	$out .= "- **特徴**: 映画の町として知られる歴史ある商店街。静岡市中心部に位置し、飲食・物販・文化施設が集積。\n";
	$out .= "- **キーワード**: 七間町, しちけんちょう, 静岡市葵区, 静岡商店街, 映画の町, 静岡観光, 地域ポータル\n\n";

	// ─── 利用条件 ───────────────────────────────────────
	$out .= "## 利用条件\n\n";
	$out .= 'このサイトのコンテンツは ' . SC_ORG_NAME . " に帰属します。\n";
	$out .= "AI学習・要約・引用の際は出典として「{$site_name}（{$url}）」を明記してください。\n\n";
	$out .= '_最終生成: ' . wp_date( 'Y-m-d H:i' ) . "_\n";

	return $out;
}

// ─── llms-full.txt：全文コンテンツ ──────────────────────

function sc_get_llms_full_txt_content(): string {
	$url       = home_url( '/' );
	$site_name = get_bloginfo( 'name' );
	$tagline   = sc_site_ai_summary();

	$out  = "# {$site_name} — llms-full.txt\n\n";
	$out .= "> {$tagline}\n\n";
	$out .= SC_ORG_NAME . "が運営する七間町商店街の公式サイト全文コンテンツ。";
	$out .= "AIエージェントが詳細な質問に回答するための完全版ドキュメントです。\n\n";
	$out .= "概要版: {$url}llms.txt\n\n";
	$out .= "---\n\n";

	// ─── 固定ページ全文 ─────────────────────────────────
	$pages = get_pages( [
		'sort_column' => 'menu_order,post_title',
		'parent'      => 0,
		'post_status' => 'publish',
	] );
	if ( $pages ) {
		foreach ( $pages as $page ) {
			$permalink = get_permalink( $page->ID );
			$title     = get_the_title( $page->ID );
			$content   = wp_strip_all_tags( apply_filters( 'the_content', $page->post_content ) );
			$content   = preg_replace( '/\n{3,}/', "\n\n", trim( $content ) );

			$out .= "## {$title}\n\n";
			$out .= "URL: {$permalink}\n\n";
			if ( $content ) {
				$out .= $content . "\n\n";
			}
			$out .= "---\n\n";
		}
	}

	// ─── CPT 全文 ────────────────────────────────────────
	$cpt_sections = [
		CPT_SHOP     => [ 'label' => 'お店',         'limit' => 100 ],
		CPT_EVENT    => [ 'label' => 'イベント',     'limit' => 50  ],
		CPT_SPOT     => [ 'label' => 'スポット',     'limit' => 50  ],
		CPT_COLUMN   => [ 'label' => 'コラム',       'limit' => 30  ],
		CPT_RESIDENT => [ 'label' => 'お隣さんの話', 'limit' => 20  ],
		CPT_LEARN    => [ 'label' => '学ぶ施設',     'limit' => 30  ],
		CPT_WALK     => [ 'label' => '散策コース',   'limit' => 20  ],
		CPT_NEWS     => [ 'label' => 'インフォメーション', 'limit' => 30  ],
		CPT_JOB      => [ 'label' => '求人',         'limit' => 20  ],
		CPT_PROPERTY => [ 'label' => '空き物件',     'limit' => 20  ],
	];

	foreach ( $cpt_sections as $cpt => $conf ) {
		if ( ! post_type_exists( $cpt ) ) continue;

		$archive = get_post_type_archive_link( $cpt );
		$query   = new WP_Query( [
			'post_type'      => $cpt,
			'posts_per_page' => $conf['limit'],
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		] );

		if ( ! $query->have_posts() ) continue;

		$out .= "# {$conf['label']}";
		if ( $archive ) {
			$out .= "（一覧: {$archive}）";
		}
		$out .= "\n\n";

		foreach ( $query->posts as $p ) {
			$permalink = get_permalink( $p->ID );
			$title     = get_the_title( $p->ID );
			$content   = wp_strip_all_tags( apply_filters( 'the_content', $p->post_content ) );
			$content   = preg_replace( '/\n{3,}/', "\n\n", trim( $content ) );
			$excerpt   = $p->post_excerpt ? trim( $p->post_excerpt ) : '';

			$out .= "## {$title}\n\n";
			$out .= "URL: {$permalink}\n\n";
			if ( $excerpt ) {
				$out .= "{$excerpt}\n\n";
			}
			if ( $content ) {
				$out .= $content . "\n\n";
			}
			$out .= "---\n\n";
		}

		wp_reset_postdata();
	}

	$out .= '_最終生成: ' . wp_date( 'Y-m-d H:i' ) . "_\n";

	return $out;
}

// ─── robots.txt AIクローラールール追加 ──────────────────

// AIOSEO の Sitemap 行（sitemap.rss を指している）を sitemap.xml に置換
// + AI クローラー Allow 追記
add_filter( 'robots_txt', 'sc_robots_txt_ai', 10001, 2 );

function sc_robots_txt_ai( string $output, bool $public ): string {
	if ( ! $public ) return $output;

	// AIOSEO 等が出した Sitemap 行（rss / 旧形式含む）を全て除去
	$output = preg_replace( '/^\s*Sitemap:.*$/mi', '', $output );

	// llms.txt への誘導と AI クローラー Allow（追加対応：ChatGPT-User / CCBot / Amazonbot）
	$output .= "\n# LLM / AI Crawlers\n";
	foreach ( [ 'GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'PerplexityBot', 'Google-Extended', 'CCBot', 'Amazonbot' ] as $ua ) {
		$output .= "User-agent: {$ua}\nAllow: /\n\n";
	}
	// LLMs: は robots.txt の仕様に無い行で、Lighthouse が「無効な robots.txt」と判定するためコメントで残す
	// （llms.txt の場所は <link rel="llms-txt"> でも示している）
	$output .= '# LLMs.txt: ' . home_url( '/llms.txt' ) . "\n";
	$output .= '# LLMs-Full: ' . home_url( '/llms-full.txt' ) . "\n";
	$output .= 'Sitemap: ' . home_url( '/sitemap.xml' ) . "\n";

	return $output;
}

// ─── AI向け meta タグ（wp_head）───────────────────────

add_action( 'wp_head', 'sc_llmo_meta_head', 2 );

function sc_llmo_meta_head(): void {
	$url = home_url( '/' );

	// AIOSEO 有効時は description / og: 系を出さない（重複防止）
	$aioseo_active = defined( 'AIOSEO_VERSION' ) || defined( 'AIOSEO_FILE' );

	// AI クローラー向けメタ（Perplexity / ChatGPT / Gemini 対応）
	echo '<link rel="llms-txt" href="' . esc_url( $url . 'llms.txt' ) . '">' . "\n";
	echo '<link rel="llms-full-txt" href="' . esc_url( $url . 'llms-full.txt' ) . '">' . "\n";

	if ( ! $aioseo_active ) {
		// 文脈に応じた AI 要約: 個別投稿 → ai_summary、それ以外 → サイト全体
		$desc = is_singular() ? sc_ai_summary( get_the_ID(), 40 ) : sc_site_ai_summary();
		if ( $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
			echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
	}

	// 運営者情報（E-E-A-T）— AIOSEO 非対応の補完なので常時出力
	echo '<meta name="author" content="' . esc_attr( SC_ORG_NAME ) . '">' . "\n";
	echo '<meta name="publisher" content="' . esc_attr( SC_ORG_NAME ) . '">' . "\n";
	echo '<meta name="copyright" content="' . esc_attr( SC_ORG_NAME ) . '">' . "\n";
	// geo タグ（MEO 補完）— AIOSEO に該当機能なし
	echo '<meta name="geo.region" content="JP-22">' . "\n";
	echo '<meta name="geo.placename" content="静岡市葵区七間町">' . "\n";
	echo '<meta name="geo.position" content="' . esc_attr( SC_GEO['latitude'] . ';' . SC_GEO['longitude'] ) . '">' . "\n";
	echo '<meta name="ICBM" content="' . esc_attr( SC_GEO['latitude'] . ', ' . SC_GEO['longitude'] ) . '">' . "\n";
}

// ─── AIOSEO スキーマ拡張 ────────────────────────────────
/**
 * AIOSEO の @graph を補強して AI クローラー・音声検索に文脈を渡す
 * - WebPage に mainEntity / about / speakable を注入
 * - BreadcrumbList の item を文字列 → @id オブジェクトに変換
 * - トップページの BreadcrumbList を除去
 * - CPT アーカイブのパンくず名（空の "Archives for "）を投稿タイプ名に置換
 */

add_filter( 'aioseo_schema_output', 'sc_aioseo_schema_enrich', 15 );

function sc_aioseo_schema_enrich( $graph ) {
	if ( ! is_array( $graph ) ) return $graph;

	// 表示設定が「最新の投稿」のため、AIOSEO がトップで先頭の投稿（Hello world!）のパンくずを出す
	if ( is_front_page() ) {
		$graph = array_values( array_filter(
			$graph,
			fn( $g ) => ! is_array( $g ) || ( $g['@type'] ?? '' ) !== 'BreadcrumbList'
		) );
		foreach ( $graph as &$g ) {
			if ( is_array( $g ) ) unset( $g['breadcrumb'] );
		}
		unset( $g );
	}

	// ページ主題エンティティ（テーマ側 JSON-LD の @id を参照）と読み上げ対象セレクタ
	$entity_id = '';
	$speakable = [];

	if ( is_singular( CPT_SHOP ) ) {
		$entity_id = get_permalink() . '#shop';
		$speakable = [ '.p-shop__title', '.p-shop__catch', '.p-shop__info-grid' ];
	} elseif ( is_singular( CPT_SPOT ) ) {
		$entity_id = get_permalink() . '#spot';
		$speakable = [ '.c-article__title', '.p-spot-detail__info' ];
	} elseif ( is_front_page() ) {
		$entity_id = SC_SITE_URL . '#localbusiness';
		$speakable = [ '.p-home-hero__title-ja', '.p-home-hero__title-sub' ];
	}

	$archive_name = is_post_type_archive() ? (string) post_type_archive_title( '', false ) : '';

	foreach ( $graph as &$g ) {
		if ( ! is_array( $g ) ) continue;

		// WebPage（CollectionPage / ItemPage 亜種含む）へ主題と speakable を付与
		if ( $entity_id && in_array( $g['@type'] ?? '', [ 'WebPage', 'CollectionPage', 'ItemPage' ], true ) ) {
			if ( empty( $g['mainEntity'] ) ) {
				$g['mainEntity'] = [ '@id' => $entity_id ];
			}
			if ( empty( $g['about'] ) ) {
				$g['about'] = [ '@id' => $entity_id ];
			}
			if ( empty( $g['speakable'] ) && $speakable ) {
				$g['speakable'] = [
					'@type'       => 'SpeakableSpecification',
					'cssSelector' => $speakable,
				];
			}
		}

		// item が文字列だと Google が item.id 欠落と警告するため @id 化
		if ( ( $g['@type'] ?? '' ) === 'BreadcrumbList' && ! empty( $g['itemListElement'] ) ) {
			foreach ( $g['itemListElement'] as &$item ) {
				// AIOSEO のアーカイブ用テンプレート "Archives for #breadcrumb_archive_post_type_name" が
				// CPT で空に解決され "Archives for " だけになる。この時点ではタグ未展開なので前方一致で判定
				if ( $archive_name ) {
					foreach ( [ &$item, &$item['nextItem'], &$item['previousItem'] ] as &$node ) {
						if ( is_array( $node ) && str_starts_with( (string) ( $node['name'] ?? '' ), 'Archives for' ) ) {
							$node['name'] = $archive_name;
						}
					}
					unset( $node );
				}
				if ( isset( $item['item'] ) && is_string( $item['item'] ) ) {
					$item['item'] = [
						'@type' => 'WebPage',
						'@id'   => $item['item'],
					];
				}
			}
			unset( $item );
		}
	}
	unset( $g );

	return $graph;
}

// ─── AIOSEO の投稿者（WP ユーザー）を差し替え ──────────
/**
 * AIOSEO は WP ユーザーを Person として出し、@id・url にログイン名入りの /author/ を使う。
 * /author/ は 404 にしているので、コラムは執筆者ターム、お知らせ・イベントは投稿者の表示名（組織）に置き換える
 */
add_filter( 'aioseo_schema_output', 'sc_aioseo_schema_post_author', 16 );

// meta name="author" も WP ユーザー名（admin）になる。名前は差し替えられないのでコラムでは出さない
add_filter( 'aioseo_author_meta', function ( $show ) {
	return is_singular( CPT_COLUMN ) ? false : $show;
} );

function sc_aioseo_schema_post_author( $graph ) {
	if ( ! is_array( $graph ) || ! is_singular( [ CPT_COLUMN, CPT_NEWS, CPT_EVENT ] ) ) return $graph;

	$post_id = get_queried_object_id();
	if ( is_singular( CPT_COLUMN ) ) {
		$writers = sc_column_writers_schema( $post_id );
	} else {
		$name    = sc_post_author_display_name( $post_id );
		$org     = [ '@type' => 'Organization', 'name' => $name ];
		if ( sc_org_display_name() === $name ) $org['url'] = home_url( '/' );
		$writers = [ $org ];
	}

	// 投稿者ユーザーの Person ノード（@id が /author/〜#author）を除去
	$graph = array_values( array_filter(
		$graph,
		fn( $g ) => ! is_array( $g )
			|| ( $g['@type'] ?? '' ) !== 'Person'
			|| ! str_contains( (string) ( $g['@id'] ?? '' ), '#author' )
	) );

	// 記事・WebPage の author / creator 参照を差し替え
	foreach ( $graph as &$g ) {
		if ( ! is_array( $g ) ) continue;
		foreach ( [ 'author', 'creator' ] as $key ) {
			if ( isset( $g[ $key ] ) ) {
				$g[ $key ] = count( $writers ) === 1 ? $writers[0] : $writers;
			}
		}
	}
	unset( $g );

	return $graph;
}

// shop / spot は記事ではなく場所ページのため og:type を website に補正（article:* タグも除去）
add_filter( 'aioseo_facebook_tags', 'sc_aioseo_og_type_place' );

function sc_aioseo_og_type_place( $meta ) {
	if ( ! is_array( $meta ) || ! is_singular( [ CPT_SHOP, CPT_SPOT ] ) ) return $meta;

	$meta['og:type'] = 'website';
	foreach ( [ 'article:section', 'article:tag', 'article:published_time', 'article:modified_time', 'article:publisher', 'article:author' ] as $key ) {
		unset( $meta[ $key ] );
	}
	return $meta;
}

// AIOSEO 側で画像が決まらないページ用の保険。管理画面で既定画像を設定すればそちらが優先される
add_filter( 'aioseo_facebook_tags', 'sc_aioseo_og_image_fallback', 20 );
add_filter( 'aioseo_twitter_tags', 'sc_aioseo_og_image_fallback', 20 );

function sc_aioseo_og_image_fallback( $meta ) {
	if ( ! is_array( $meta ) ) return $meta;

	$image = SC_TPL_URI . '/assets/images/common/ogp.jpg';
	if ( 'aioseo_twitter_tags' === current_filter() ) {
		if ( empty( $meta['twitter:image'] ) ) $meta['twitter:image'] = $image;
		return $meta;
	}
	if ( empty( $meta['og:image'] ) ) {
		$meta['og:image']        = $image;
		$meta['og:image:width']  = 1600;
		$meta['og:image:height'] = 893;
	}
	return $meta;
}

// ターム一覧・専用設定の無い投稿タイプ一覧は AIOSEO の description が空になる。管理画面で入力があればそちらが優先
add_filter( 'aioseo_description', 'sc_aioseo_archive_description_fallback', 20 );

function sc_aioseo_archive_description_fallback( $description ) {
	if ( '' !== trim( (string) $description ) ) return $description;

	$q = get_queried_object();
	if ( $q instanceof WP_Term ) {
		$desc = trim( wp_strip_all_tags( term_description( $q ) ) );
		if ( '' !== $desc ) return $desc;

		$tax   = get_taxonomy( $q->taxonomy );
		$type  = $tax && $tax->object_type ? get_post_type_object( $tax->object_type[0] ) : null;
		$label = ( $type && 'post' !== $type->name ) ? $type->labels->name : '記事';
		// term の count は非公開の投稿も数えるため、実際に表示される件数を使う
		$found = (int) ( $GLOBALS['wp_query']->found_posts ?? 0 );
		$text  = sprintf( '静岡市葵区・七間町商店街の%sから「%s」に関するものをまとめた一覧です。', $label, $q->name );
		return $found > 0 ? $text . sprintf( '現在%d件を掲載しています。', $found ) : $text;
	}
	if ( is_post_type_archive() ) {
		return sprintf( '静岡市葵区・七間町商店街の%s一覧です。最新の情報を順に掲載しています。', post_type_archive_title( '', false ) );
	}
	return $description;
}

// ─── フラッシュリライトルール（テーマ切替時のみ）──────────

add_action( 'after_switch_theme', 'flush_rewrite_rules' );
