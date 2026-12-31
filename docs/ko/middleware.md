# 라우팅과 미들웨어 파이프라인

[English](../middleware.md) · 코드: [`system/Routing/`](../../system/Routing/), [`system/Middleware/`](../../system/Middleware/), [`system/Kernel.php`](../../system/Kernel.php) · 테스트: [`tests/router.php`](../../tests/router.php)

## 고정된 훅에서 파이프라인으로

예전 라우터는 모든 요청에서 같은 훅 다섯 개를 정해진 순서로 실행했습니다.

```text
middleware() -> guard() -> interceptor('before') -> pipe() -> controller -> interceptor('after') -> filter()
```

어떤 기능이든 이 자리 중 하나에 맞춰야 했고, 모든 라우트에서 모든 훅이 실행되었습니다. 시간 측정이나 헤더처럼 컨트롤러 앞뒤에서 모두 일해야 하는 코드는 메서드 두 개로 나뉘었습니다.

파이프라인은 정해진 자리 대신 목록을 씁니다. 미들웨어는 요청과 함께, "내 뒤에 있는 모든 것"을 뜻하는 `$next`를 받습니다.

```php
class SecurityHeaders implements Middleware {
    public function process(Request $request, callable $next): Response {
        $response = $next($request);                     // 나머지 애플리케이션을 실행합니다
        return $response->withHeader('X-Frame-Options', 'DENY');
    }
}
```

미들웨어는 `$next` 앞에서 일할 수도 있고(요청을 검사하고, 응답을 돌려주거나 예외를 던져 일찍 끝내기), 뒤에서 일할 수도 있고(응답 고치기), 둘 다 할 수도 있습니다.

## 양파가 만들어지는 과정

`Pipeline::process()`는 핸들러를 안쪽부터 바깥쪽으로 감쌉니다. 목록이 `[A, B]`이고 핸들러가 `H`라면 이렇게 됩니다.

```php
$next = H;
$next = fn ($request) => B->process($request, $next);   // B가 H를 감쌉니다
$next = fn ($request) => A->process($request, $next);   // A가 B를 감쌉니다
return $next($request);
```

그래서 실행 순서는 `A 앞부분 -> B 앞부분 -> H -> B 뒷부분 -> A 뒷부분`입니다. *middleware wraps like an onion and can stop early* 테스트가 바로 이 순서를 확인합니다.

## 미들웨어를 붙이는 곳

| 범위 | 선언하는 곳 | 예 |
| --- | --- | --- |
| 전체 | `Application::create()` | `SecurityHeaders`, `HandleErrors` |
| 그룹 | `$routes->group(..., middleware: [...])` | 모든 쓰기 라우트의 `ReadOnlyMode` |
| 라우트 | `->middleware(...)` | 라우트 하나에만 필요한 것 |

커널은 전체, 그룹, 라우트 순서로 실행합니다. 라우트를 찾는 일은 전체 미들웨어 안쪽에서 일어나므로, 전체 미들웨어는 404 응답에서도 실행됩니다.

순서는 중요합니다. `SecurityHeaders`가 `HandleErrors`보다 앞에 있으므로, 예외는 먼저 `HandleErrors`에서 오류 응답이 되고 그 응답이 다시 `SecurityHeaders`를 지나갑니다. 둘을 바꾸면 오류 응답에서 보안 헤더가 빠집니다.

## 라우트

```php
$routes->get('/foo/{fooId:\d+}', [SampleController::class, 'foo'])->name('foo.show');

$routes->group('/api', function (Routes $routes): void {
    $routes->get('/items/{id}', [ItemController::class, 'show'])->name('items.show');  // GET /api/items/{id}, 이름은 api.items.show
}, middleware: [RequireToken::class], name: 'api.');

$routes->url('api.items.show', ['id' => 'a/b', 'page' => 2]);   // /api/items/a%2Fb?page=2
```

- 라우트는 경로를 정규식으로 바꿔 둡니다. `{fooId}`는 이름 있는 그룹 `(?P<fooId>[^/]+)`이 됩니다. `{fooId:\d+}`처럼 쓰면 그룹 안에 직접 쓴 식이 들어가므로, 맞지 않는 값은 `404`입니다.
- 라우트는 선언한 순서대로 비교합니다. 경로는 맞는데 메서드가 다르면 `Allow` 헤더와 함께 `405`로 응답하고, `OPTIONS`에는 같은 목록으로 답합니다.
- 컨트롤러 메서드와 `{이름}`은 선언할 때 검사합니다. 그래서 오타나 중복된 `{id}`는 그 URL에 첫 요청이 올 때가 아니라 시작할 때 드러납니다.
- `url()`은 값을 인코딩하고, 빠진 매개변수가 있으면 실패하며, 남는 매개변수는 쿼리 문자열로 만듭니다.

## 실무용 라우터에 더 있는 것

생략할 수 있는 경로 조각, 빠른 비교를 위해 하나로 합친 정규식이나 트리, 라우트 표 캐시, 도메인과 스킴별 라우팅, 그리고 프레임워크끼리 미들웨어를 함께 쓸 수 있게 하는 PSR-7·PSR-15 인터페이스가 있습니다.
