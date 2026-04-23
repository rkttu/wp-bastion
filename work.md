\# wp-bastion — AI 코딩 에이전트 작업 지침서



> \*\*문서 상태:\*\* Draft v1

> \*\*대상 저장소:\*\* 신규 (`wp-bastion`, 독립 저장소)

> \*\*선행 작업:\*\* `pressento/wp-scopio` 아카이빙 처리 (별도 PR)



\---



\## 0. 한 줄 요약



WordPress 사이트의 \*\*모든 포스트를 기본적으로 사내 IP 대역에서만 볼 수 있게\*\* 차단하고, \*\*관리자가 선택한 글만 외부에 공개\*\*할 수 있게 만드는 독립 플러그인을 신규 개발한다. 외부 의존성 없음, fail-closed, 엔터프라이즈 사용 전제.



\---



\## 1. 배경



\### 1.1 요건



> 모든 글을 기본적으로 특정 IP 대역에서만 볼 수 있게 제한하고, 선택한 글만 공개적으로 보이게 만든다. 회사에는 여러 오피스 브랜치가 있고 브랜치마다 CIDR 대역이 다르다.



\### 1.2 선행 실험



이 요건을 기존 오픈소스 플러그인 \*\*Scopio\*\*(`pressento/wp-scopio`)의 companion으로 확장하는 방안을 검토했으나, 다음 이유로 \*\*Bastion을 독립 플러그인으로 신규 구현\*\*하기로 결정했다.



1\. Scopio의 allowlist 모델을 반전시키는 것은 본체의 설계 철학과 배치된다.

2\. companion 구조는 플러그인 의존성·상호 배제·버전 호환 매트릭스 등 부수 복잡도를 낳는다.

3\. 현 시점에 Scopio는 아직 실운영에 채택되지 않은 상태라, 호환성 부담 없이 아카이빙 가능하다.



따라서 Scopio 저장소는 별도 PR로 아카이빙하고, Bastion은 새 저장소에서 \*\*처음부터 단순한 정책 모델로\*\* 구현한다.



\### 1.3 사이트 상태



현재 대상 사이트는 셋업 단계이며, 남아있는 포스트는 모두 \*\*폐기 가능한 테스트 컨텐츠\*\*이다. 따라서:



\- 기존 포스트 마이그레이션 고려 불필요

\- 활성화 시점의 기존 포스트 일괄 처리 로직 불필요

\- 운영 중 점진적 도입 시나리오 불필요



이 전제로 지침서는 작성되었다. 향후 다른 프로젝트에 Bastion을 도입할 때는 별도 런북이 필요하다.



\---



\## 2. 설계 원칙



1\. \*\*Fail-closed.\*\* 판단 불가, 설정 부재, 예외 발생 등 모든 비정상 경로에서 결과는 "차단".

2\. \*\*정책 단순성.\*\* 판단 로직은 3분기 이내. 관리자가 외울 개념은 "Zone"과 "외부 공개 체크박스" 두 가지.

3\. \*\*감사 가능성.\*\* 모든 정책 결정이 단일 함수로 수렴하며, 결정 근거를 설명할 수 있어야 한다.

4\. \*\*외부 의존성 제로.\*\* 다른 플러그인이나 외부 서비스 없이 동작한다. (리버스 프록시는 선택적)

5\. \*\*활성화 = 정책 선언.\*\* 플러그인이 활성화되어 있으면 정책이 집행된다. 유예 모드·관대 모드 없음.



\---



\## 3. 개념 모델



\### 3.1 Zone



\*\*Zone\*\*은 이름을 가진 CIDR 범위의 묶음이다. 사내 오피스 브랜치 단위에 대응한다.



예:

\- Zone `seoul-hq` → `10.10.0.0/16`

\- Zone `busan-office` → `10.20.0.0/16`

\- Zone `vpn` → `10.100.0.0/24`, `10.100.1.0/24`

\- Zone `partner-a` → `203.0.113.0/24`



Zone은 커스텀 taxonomy(`bastion\_zone`)로 구현한다. 각 term의 meta에 CIDR 목록을 저장한다.



\### 3.2 포스트의 Zone 할당 (선택적)



포스트는 0개 이상의 Zone에 할당될 수 있다.



\- \*\*할당 없음 (기본)\*\*: "어떤 Zone에든 매칭되면 visible" — 사내 전체 허용.

\- \*\*특정 Zone 할당\*\*: "해당 Zone(들)에 매칭되어야만 visible" — 브랜치별 차별 접근.



\### 3.3 외부 공개 체크박스



포스트별 메타 `\_bastion\_external\_public`. 체크 시 \*\*모든 IP 제한을 우회\*\*하여 전 세계에 공개된다.



\### 3.4 판단 로직 (전체)



```

function can\_view( post, visitor\_ip ):

&#x20;   if post.meta.\_bastion\_external\_public == 1:

&#x20;       return true

&#x20;   

&#x20;   if post has zone assignments:

&#x20;       return any( zone.matches(visitor\_ip) for zone in post.zones )

&#x20;   

&#x20;   return any( zone.matches(visitor\_ip) for zone in all\_defined\_zones )

```



\*\*주의\*\*: `all\_defined\_zones`가 비어있으면 마지막 분기는 `any(\[])` = `false`이므로 \*\*전면 차단\*\*된다. 이는 의도된 fail-closed 동작이다.



\---



\## 4. 가시성 매트릭스



| # | 외부 공개 | Zone 할당 | 방문자 IP | 결과 |

|---|---|---|---|---|

| 1 | 아니오 | 없음 | 어떤 Zone에 매칭 | \*\*Visible\*\* |

| 2 | 아니오 | 없음 | 어떤 Zone에도 미매칭 | \*\*404\*\* |

| 3 | 아니오 | 없음 | 정의된 Zone이 0개 | \*\*404\*\* (전면 차단) |

| 4 | 아니오 | `seoul-hq` | `seoul-hq` 매칭 | \*\*Visible\*\* |

| 5 | 아니오 | `seoul-hq` | `busan-office` 매칭 | \*\*404\*\* |

| 6 | 아니오 | `seoul-hq`, `busan-office` | `busan-office` 매칭 | \*\*Visible\*\* |

| 7 | \*\*예\*\* | 없음 | 외부 IP | \*\*Visible\*\* |

| 8 | \*\*예\*\* | `seoul-hq` | 외부 IP | \*\*Visible\*\* (외부 공개가 우선) |

| 9 | 아니오 | 없음 | 외부 IP, \*\*로그인한 에디터\*\* | \*\*Visible\*\* (편집 권한 우회) |



\---



\## 5. 저장소 구조



```

wp-bastion/

├── .github/

│   └── workflows/

│       ├── test.yml

│       └── release.yml

├── bastion.php                      ← 메인 엔트리

├── uninstall.php

├── readme.txt                       ← WordPress.org 스타일

├── README.md                        ← GitHub 스타일

├── LICENSE                          ← Apache-2.0

├── composer.json

├── phpunit.xml.dist

├── phpcs.xml.dist

├── includes/

│   ├── class-bootstrap.php

│   ├── class-cidr-matcher.php       ← IPv4/IPv6 CIDR 파서 + 매칭

│   ├── class-ip-resolver.php        ← REMOTE\_ADDR / X-Forwarded-For 처리

│   ├── class-zone-taxonomy.php      ← bastion\_zone taxonomy 등록/UI

│   ├── class-zone-repository.php    ← Zone 조회·캐싱

│   ├── class-visibility-service.php ← 판단 로직의 단일 진입점

│   ├── class-query-filter.php       ← pre\_get\_posts, REST, 사이트맵, 피드

│   ├── class-singular-guard.php     ← template\_redirect 단건 차단

│   ├── class-meta-box.php           ← 편집 화면 체크박스 (classic + block)

│   ├── class-settings-page.php      ← Settings → Bastion

│   ├── class-admin-notices.php      ← 활성화 경고, 헬스체크

│   └── helpers.php

├── assets/

│   ├── block-editor.js              ← PluginDocumentSettingPanel

│   ├── block-editor.asset.php

│   └── admin.css

├── languages/

│   └── bastion.pot

├── tests/

│   ├── bootstrap.php

│   ├── test-cidr-matcher.php

│   ├── test-ip-resolver.php

│   ├── test-visibility-service.php

│   ├── test-query-filter.php

│   ├── test-singular-guard.php

│   ├── test-meta-box.php

│   ├── test-activation.php

│   └── fixtures/

└── docker/

&#x20;   ├── Dockerfile

&#x20;   ├── Dockerfile.test

&#x20;   ├── docker-compose.yml

&#x20;   ├── docker-compose.test.yml

&#x20;   └── wp-setup.sh

```



\---



\## 6. 기능 요구사항



\### 6.1 Zone 관리



\- 커스텀 taxonomy `bastion\_zone` (hierarchical: false, public: false, show\_in\_rest: true).

\- 관리 메뉴: \*\*Bastion → Zones\*\* (최상위 메뉴 또는 Settings 하위 중 택1, 기본은 Settings 하위).

\- 각 Zone에 대해:

&#x20; - 이름 (term name)

&#x20; - 슬러그 (term slug, URL-safe)

&#x20; - 설명 (선택)

&#x20; - CIDR 목록 — term meta `bastion\_zone\_cidrs`, 줄바꿈 구분 텍스트

\- CIDR 입력 형식:

&#x20; - 한 줄에 하나의 CIDR 또는 단일 IP (`/32` 자동 적용)

&#x20; - `#` 이후는 주석

&#x20; - 빈 줄 허용

&#x20; - IPv4/IPv6 혼재 허용

&#x20; - 저장 시 파싱 검증, 유효하지 않은 항목은 저장 전 경고(sanitize callback)



\### 6.2 포스트 편집 UI



\*\*Zone 할당 메타박스:\*\*

\- 포스트 편집 화면 사이드바에 "Bastion Zones" 패널.

\- 체크박스 리스트로 정의된 Zone 중 0개 이상 선택.

\- 블록 에디터: `PluginDocumentSettingPanel` + `useEntityProp`.

\- 클래식 에디터: `add\_meta\_box()`.



\*\*외부 공개 체크박스:\*\*

\- 별도 패널 "Bastion External Visibility" 또는 같은 패널 하단.

\- 체크박스 1개: "이 포스트를 외부에 공개 (모든 IP 제한 우회)".

\- 메타 키: `\_bastion\_external\_public`, 값 `'1'` 또는 삭제.

\- `register\_post\_meta()`로 REST 노출, `auth\_callback`은 `edit\_post` 권한.



\*\*지원 포스트 타입:\*\*

\- 기본: `post`, `page`.

\- 필터: `bastion/supported\_post\_types` (배열 반환).



\### 6.3 설정 페이지 (Settings → Bastion)



단일 탭 또는 섹션 분리:



\*\*섹션 1: Trusted Proxy\*\*

\- 토글: "리버스 프록시 뒤에서 동작" (기본 off)

\- 텍스트 영역: 신뢰 프록시 CIDR 목록

\- 텍스트 입력: 신뢰 헤더 우선순위 (기본 `Forwarded, X-Forwarded-For, X-Real-IP`)



\*\*섹션 2: 진단 (읽기 전용)\*\*

\- "현재 이 요청의 방문자 IP: `XXX.XXX.XXX.XXX`"

\- "어떤 Zone에 매칭되는가: `\[seoul-hq]` 또는 `(없음)`"

\- "정의된 Zone 수: N개"

\- "정의된 CIDR 총 수: M개"



이 진단 블록은 관리자가 설정이 의도대로 동작하는지 \*\*즉시 검증\*\*할 수 있게 하는 가장 중요한 UI이다. 반드시 포함해야 한다.



\*\*섹션 3: Zone 목록 (바로가기)\*\*

\- 등록된 Zone 목록과 각 CIDR 수 요약.

\- "Zone 관리" 링크.



\### 6.4 Trusted Proxy 처리 (자체 구현)



`class-ip-resolver.php`:



\- 기본: `$\_SERVER\['REMOTE\_ADDR']` 반환.

\- Trusted Proxy Mode 활성 + `REMOTE\_ADDR`이 신뢰 프록시 CIDR에 매칭되면:

&#x20; - 설정된 헤더 우선순위 순회.

&#x20; - `Forwarded` 헤더는 RFC 7239 파싱 (key=value 형식).

&#x20; - `X-Forwarded-For`는 쉼표 구분, \*\*좌측 첫 non-trusted IP\*\* 선택.

&#x20; - `X-Real-IP`는 단일 값.

\- 유효한 IP가 없으면 `REMOTE\_ADDR`로 fallback.

\- 모든 경로에서 \*\*예외 없이 IP 문자열 반환\*\* (빈 문자열이라도).



\### 6.5 CIDR 매칭 엔진 (자체 구현)



`class-cidr-matcher.php`:



\- IPv4/IPv6 모두 지원.

\- `/N` 표기만 지원 (서브넷 마스크 표기 `255.255.0.0` 불지원).

\- 단일 IP 입력은 `/32` (IPv4) 또는 `/128` (IPv6) 자동.

\- 내부적으로 정수/이진 비교로 매칭 (`inet\_pton` 기반).

\- 무효 입력은 \*\*매칭에서 제외\*\*하되 예외 던지지 않음 (sanitize 단계에서 걸러냄).

\- 단위 테스트 필수 (IPv4 경계, IPv6 경계, 무효 입력, 공집합).



\### 6.6 정책 집행 표면



모든 포스트 가시성 의사결정 경로에 훅을 건다:



| 표면 | 훅 |

|---|---|

| Singular 프런트엔드 | `template\_redirect` (`class-singular-guard.php`) |

| 리스팅 쿼리 | `pre\_get\_posts` (`post\_\_not\_in` 주입) |

| REST 단건 | `rest\_prepare\_{post\_type}` |

| REST 컬렉션 | `rest\_{post\_type}\_query` |

| XML 사이트맵 | `wp\_sitemaps\_posts\_query\_args` |

| RSS/Atom 피드 | `pre\_get\_posts` (is\_feed 분기) |

| Query Loop 블록 | `query\_loop\_block\_query\_vars` |

| 검색 | `pre\_get\_posts` (자동 적용) |

| 아카이브 | `pre\_get\_posts` (자동 적용) |



차단된 싱글 요청은 \*\*404 응답\*\* (403이 아닌 이유: 컨텐츠 존재 자체를 숨김).



\### 6.7 권한 우회



다음은 정책을 우회한다 (Scopio 본체의 우회 정책과 동일):



\- `edit\_post` 권한을 가진 사용자가 해당 포스트에 접근 시.

\- REST API에서 `edit\_posts` 권한을 가진 인증된 요청.



`/wp-admin/\*`, `/wp-login.php`, `/wp-json/wp/v2/settings` 등 \*\*관리 표면\*\*은 정책 대상이 아니다.



\### 6.8 활성화 시 안전장치



`register\_activation\_hook`에서:



1\. PHP 버전 검사 (`< 8.1`이면 활성화 중단).

2\. WordPress 버전 검사 (`< 6.5`이면 활성화 중단).

3\. 데이터베이스 스키마 초기화 불필요 (taxonomy 등록으로 충분).



활성화 직후 관리자 화면에서:



\- Zone이 0개면 `notice-warning`: "Bastion이 활성화되었지만 정의된 Zone이 없어 외부 접근이 전면 차단된 상태입니다. Bastion → Zones에서 사내 IP 대역을 등록하십시오."

\- 현재 관리자 IP가 어떤 Zone에도 매칭되지 않으면 `notice-info`: "현재 당신의 IP(`XXX.XXX.XXX.XXX`)는 어떤 Zone에도 매칭되지 않습니다. 로그아웃 상태에서는 프런트엔드에 접근할 수 없습니다."



이 경고는 \*\*비활성화(dismiss) 가능\*\*하지만 영구 무시되지 않고 세션 단위로만 숨긴다.



\### 6.9 공개 API (훅·필터·함수)



\*\*필터:\*\*



| 필터 | 시그니처 | 용도 |

|---|---|---|

| `bastion/supported\_post\_types` | `string\[]` | 정책 적용 포스트 타입 |

| `bastion/client\_ip` | `string` | 최종 해석된 방문자 IP override |

| `bastion/can\_view\_post` | `bool, int $post\_id, string $ip` | 단일 포스트 가시성 override |

| `bastion/zone\_cidrs` | `string\[], string $zone\_slug` | Zone의 CIDR 목록 override |

| `bastion/trusted\_proxy\_mode` | `bool` | Trusted Proxy 모드 override |

| `bastion/trusted\_proxy\_cidrs` | `string\[]` | 신뢰 프록시 CIDR override |

| `bastion/trusted\_ip\_headers` | `string\[]` | 신뢰 헤더 우선순위 override |



\*\*함수:\*\*



```php

bastion\_get\_client\_ip(): string

bastion\_can\_view\_post( int $post\_id, ?string $ip = null ): bool

bastion\_get\_matching\_zones( ?string $ip = null ): array  // zone slugs

bastion\_filter\_visible\_post\_ids( array $post\_ids, ?string $ip = null ): array

```



\*\*액션:\*\*



| 액션 | 시점 |

|---|---|

| `bastion/post\_blocked` | 포스트가 정책으로 차단될 때 (로깅 포인트) |

| `bastion/settings\_saved` | 설정 페이지 저장 후 |



\---



\## 7. 구현 태스크



\### Phase 1 — 기반



\- \[ ] 저장소 초기화 (`composer init`, `phpunit.xml.dist`, `phpcs.xml.dist`, GitHub Actions 스켈레톤).

\- \[ ] `bastion.php` 메인 엔트리 + `Bootstrap` 클래스.

\- \[ ] `uninstall.php` (모든 `\_bastion\_external\_public` 메타 삭제, 옵션 삭제, Zone term 삭제).

\- \[ ] Docker 개발 환경 (`docker-compose.yml`, `wp-setup.sh`).

\- \[ ] `Apache-2.0` 라이선스 추가.



\### Phase 2 — CIDR \& IP 해석



\- \[ ] `CidrMatcher` 클래스 + 단위 테스트 (IPv4, IPv6, 경계, 무효 입력).

\- \[ ] `IpResolver` 클래스 + 단위 테스트 (REMOTE\_ADDR, XFF 단일/다중, Forwarded RFC 7239, 잘못된 헤더).

\- \[ ] CIDR 텍스트 파서 (주석·빈 줄 처리).



\### Phase 3 — Zone 모델



\- \[ ] `bastion\_zone` taxonomy 등록.

\- \[ ] Zone term meta(`bastion\_zone\_cidrs`) 등록 및 sanitize.

\- \[ ] Zone 관리 UI (term 편집 화면에 CIDR textarea 추가).

\- \[ ] `ZoneRepository` (정적 캐시, `wp\_cache\_set` 활용).



\### Phase 4 — 판단 로직



\- \[ ] `VisibilityService::can\_view\_post()` — 3분기 로직 구현.

\- \[ ] `VisibilityService::matching\_zone\_slugs()`.

\- \[ ] `VisibilityService::filter\_visible\_post\_ids()` (batch).

\- \[ ] 권한 우회 (`edit\_post`) 처리.

\- \[ ] 단위 테스트 — §4 매트릭스 9행 전체.



\### Phase 5 — 정책 집행



\- \[ ] `SingularGuard` (template\_redirect, 404 응답).

\- \[ ] `QueryFilter::apply\_to\_main\_query()` (pre\_get\_posts).

\- \[ ] REST 단건/컬렉션 필터.

\- \[ ] 사이트맵 필터.

\- \[ ] 피드 필터.

\- \[ ] Query Loop 블록 필터.

\- \[ ] 각 표면별 테스트.



\### Phase 6 — 포스트 편집 UI



\- \[ ] `\_bastion\_external\_public` 메타 `register\_post\_meta()`.

\- \[ ] 블록 에디터 패널 (`assets/block-editor.js`, `@wordpress/plugins` + `@wordpress/editor`).

\- \[ ] 클래식 에디터 메타박스.

\- \[ ] Zone 할당 UI (taxonomy 표준 meta box 또는 커스텀).



\### Phase 7 — 설정 페이지



\- \[ ] `Settings → Bastion` 페이지 등록.

\- \[ ] Trusted Proxy 섹션 (Settings API).

\- \[ ] 진단 섹션 (현재 IP, 매칭 Zone 실시간 표시).

\- \[ ] Zone 요약 섹션.



\### Phase 8 — 관리자 경고 \& 헬스체크



\- \[ ] Zone 0개 경고.

\- \[ ] 관리자 IP 미매칭 경고.

\- \[ ] WordPress Site Health 통합 ("Bastion — 정책 상태").



\### Phase 9 — i18n \& 접근성



\- \[ ] 모든 사용자 대면 문자열 `\_\_()` / `esc\_html\_\_()`.

\- \[ ] `languages/bastion.pot` 생성.

\- \[ ] ARIA 속성 검토 (폼 레이블, 경고 role).



\### Phase 10 — 문서



\- \[ ] `README.md` (GitHub 스타일): 설치, 빠른 시작, 개념 모델, API 레퍼런스.

\- \[ ] `readme.txt` (WP.org 스타일): 추후 배포 시 대비.

\- \[ ] `docs/trusted-proxy.md` — NGINX/Caddy/YARP/Cloudflare 레시피.

\- \[ ] `docs/api-reference.md` — 훅·필터·함수.

\- \[ ] `docs/operations.md` — 운영 팁 (Zone 변경 시 캐시 플러시 등).



\### Phase 11 — 최종 검증



\- \[ ] `docker compose up -d` 개발 환경에서 수동 시나리오 통과.

\- \[ ] `docker compose -f docker-compose.test.yml up` 전체 그린.

\- \[ ] PHPCS 경고 0.

\- \[ ] README의 "Quick Start"를 따라 처음부터 재현.



\---



\## 8. 테스트 요구사항



\### 8.1 자동 테스트 매트릭스



\- §4의 9행 매트릭스 전부 자동 테스트 케이스로 존재.

\- 각 정책 집행 표면(§6.6)에 대해 "차단된 포스트가 응답에서 제외됨" 검증.

\- `CidrMatcher`: IPv4/IPv6 경계, `/0`, `/32`, `/128`, 무효 입력.

\- `IpResolver`: Trusted Proxy off/on 조합, XFF 다중 IP, 위조된 헤더가 off 모드에서 무시되는지.

\- 활성화: PHP/WP 버전 미만에서 활성화 거부.

\- Uninstall: 메타·옵션·term 모두 정리.



\### 8.2 수동 시나리오 (개발 환경)



1\. 플러그인 활성화 직후 프런트엔드 접근 → 전면 차단 경고 + 404.

2\. Zone `intranet` 추가, `10.0.0.0/8` 등록 → 사내에서는 정상 노출.

3\. 외부 IP로 시뮬레이션(`X-Forwarded-For` 수동 주입 + Trusted Proxy 설정) → 404.

4\. 포스트 편집에서 "외부 공개" 체크 → 외부 IP에서도 visible.

5\. Zone 2개(`seoul`, `busan`) 추가, 특정 포스트에 `seoul`만 할당 → `busan` IP에서는 404.

6\. Zone의 CIDR 삭제 → 해당 Zone 포스트 전체 차단.

7\. 관리자 로그인 상태로 차단된 포스트 URL 접근 → visible.

8\. Settings → Bastion의 진단 섹션이 실제 IP와 매칭 Zone을 정확히 보여주는지.



\---



\## 9. 코드 품질 기준



\- \*\*PHP:\*\* 8.1+

\- \*\*타입 선언:\*\* 모든 파라미터·리턴 타입 힌트 의무.

\- \*\*네임스페이스:\*\* `Pressento\\Bastion\\`

\- \*\*함수 프리픽스:\*\* 전역 함수는 `bastion\_`

\- \*\*훅 네임스페이스:\*\* `bastion/...` (슬래시)

\- \*\*PHPCS:\*\* WordPress Coding Standards + PHPCompatibility.

\- \*\*PHPStan:\*\* level 6 이상 통과.

\- \*\*i18n:\*\* 텍스트 도메인 `bastion`.

\- \*\*국제화 대상:\*\* 모든 관리자 화면 텍스트, 오류 메시지, README는 영문 원본.

\- \*\*주석 원칙:\*\* "왜 이렇게 했는가"를 짧게. "무엇을 하는가"는 코드로.



\---



\## 10. 보안 고려사항 (필수 검토)



1\. \*\*Nonce:\*\* 설정 페이지 저장, 메타박스 저장 모두 `wp\_nonce\_field` + `check\_admin\_referer`.

2\. \*\*Capability:\*\* 설정 페이지는 `manage\_options`, 포스트 메타 저장은 `edit\_post($post\_id)`.

3\. \*\*Escape:\*\* 출력은 전부 `esc\_html`, `esc\_attr`, `esc\_url`. CIDR 표시도 예외 없음.

4\. \*\*SQL:\*\* 직접 SQL 금지, WP\_Query/get\_terms/meta API만 사용.

5\. \*\*헤더 파싱:\*\* Trusted Proxy off 상태에서는 어떤 forwarding 헤더도 읽지 않음.

6\. \*\*타이밍 공격 고려 없음:\*\* CIDR 매칭은 공개 정보 기준이므로 상수 시간 필요 없음.

7\. \*\*404 vs 403:\*\* 항상 404 (존재 은닉). 관리자 디버깅 모드에서도 바꾸지 않음.



\---



\## 11. 문서화 요구사항



\### 11.1 `README.md` 필수 섹션



1\. What Bastion Is

2\. Design Principles (§2)

3\. Quick Start (Zone 하나 만들고 동작 확인하기까지 5분)

4\. Concept Model (§3)

5\. Visibility Matrix (§4)

6\. Settings Reference

7\. Trusted Proxy Configuration (NGINX/Caddy/YARP 최소 3개 레시피)

8\. Public API (훅·필터·함수)

9\. FAQ

10\. Contributing

11\. License (Apache-2.0)



\### 11.2 인라인 주석 원칙



\- 공개 함수에 PHPDoc 완비.

\- 보안 결정이 걸린 라인 위에는 근거 주석 필수 (예: "XFF 좌측 첫 IP를 쓰는 이유: ...").



\---



\## 12. 구현하지 않을 것 (Non-goals)



\- ❌ Scopio companion 모드 (별개 플러그인)

\- ❌ 국가 기반 GeoIP 차단

\- ❌ 역할 기반 가시성 (Zone ∧ Role 교집합)

\- ❌ Deny/denylist 의미론

\- ❌ WAF 기능 (서버 레벨 차단은 하지 않음. 컨텐츠 응답 제어만)

\- ❌ 프런트엔드 설정 UI (관리자 화면 전용)

\- ❌ 차단 로그 내장 (액션 훅 제공, 저장은 타 플러그인 책임)

\- ❌ 유예 모드 / 관대 모드 / 점진 배포 모드

\- ❌ 기존 사이트 마이그레이션 도구 (셋업 단계 사이트 전제)



\---



\## 13. Definition of Done



\- \[ ] §7의 모든 Phase 체크박스 완료.

\- \[ ] §8.1 자동 테스트 전부 그린, 커버리지 80% 이상.

\- \[ ] §8.2 수동 시나리오 8개 전부 통과.

\- \[ ] PHPCS / PHPStan 경고 0.

\- \[ ] `README.md`가 §11.1 섹션을 모두 포함.

\- \[ ] 개발 환경(`docker compose up -d`)에서 처음 설치하는 신규 개발자가 README의 Quick Start만 보고 플러그인이 동작함을 확인 가능.

\- \[ ] 사이트 셋업 직후 플러그인 활성화 → Zone 등록 → 사내 접근 정상 / 외부 404가 수동 재현됨.



\---



\## 14. 참고 자원



\- 본 프로젝트의 선행 실험: (아카이빙 예정) `pressento/wp-scopio` — Zone 개념 및 taxonomy 구조의 레퍼런스.

\- RFC 7239 (Forwarded HTTP Extension) — `Forwarded` 헤더 파싱 기준.

\- WordPress 6.5+ 블록 에디터 플러그인 API (`@wordpress/plugins`, `@wordpress/editor`).

\- WordPress Coding Standards (PHPCS 룰셋).



\---



\## 부록 A. 네이밍 고정



이후 문서·코드에서 다음 용어를 \*\*고정\*\*해 사용한다. 혼용 금지.



| 개념 | 용어 |

|---|---|

| 플러그인 | \*\*Bastion\*\* (고유명), `wp-bastion` (슬러그) |

| IP 대역의 묶음 | \*\*Zone\*\* (not Group, Branch, Office) |

| 외부 공개 플래그 | \*\*External Public\*\* (not public, override, exception) |

| 정책 방향 | \*\*fail-closed\*\* (not default-deny, deny-by-default) |

| 우회 대상 | \*\*Edit Capability Bypass\*\* (not admin bypass) |



