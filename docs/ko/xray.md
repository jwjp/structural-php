# 요청 X-ray

[English](../xray.md) · 코드: [`system/Debug/`](../../system/Debug/) · 테스트: [`tests/debug.php`](../../tests/debug.php)

![요청 하나의 X-ray. 미들웨어, 라우트, 서비스, 컨트롤러, SQL이 겹친 줄로 나오고 줄마다 걸린 시간이 있습니다](../images/xray.png)

다른 문서는 부품을 하나씩 설명합니다. X-ray는 실제 요청 하나에서 모든 부품이 함께 일하는 모습을 보여 줍니다.

## 사용법

`composer start`로 실행하면 켜져 있습니다. 요청을 보낸 다음 `http://127.0.0.1:8000/_trace`를 여세요. 응답마다 자기 기록의 주소도 들어 있습니다.

```text
X-Trace: /_trace/01a2c98575ba9bcd
```

서버 없이도 볼 수 있습니다.

```bash
php bin/console trace GET /foo
php bin/console trace POST /foobar fooMessage=hello barComment=world
```

요청을 실제로 실행하므로 `POST`는 설정된 데이터베이스에 값을 씁니다. Windows의 Git Bash는 `/foo`를 Windows 경로로 바꾸므로 첫 슬래시를 빼고 `foo`라고 쓰세요.

## 무엇을 볼까

- **양파.** `HandleErrors`는 `SecurityHeaders` *안에서* 실행되므로 그 아래에 들여 써 있습니다. 미들웨어 줄을 펼치면 `$next`를 불렀는지 알 수 있습니다. `READ_ONLY = "true"`로 두면 `POST`는 `ReadOnlyMode`에서 멈추고 컨트롤러는 나타나지 않습니다.
- **자동으로 이어 주기.** `SampleService`를 직접 만드는 코드는 없습니다. `SampleController`가 `SampleService`를, 그것이 `SampleModel`을, 그것이 `PDO`를 요청합니다. 그래서 세 줄이 겹쳐 있습니다.
- **필요할 때만 만들기.** `GET /`에는 `PDO` 줄이 없습니다. 연결은 싱글턴 팩토리이고 그 화면에는 필요하지 않기 때문입니다.
- **라우트 순서.** `route` 줄을 펼치면 맞는 라우트를 찾을 때까지 비교한 라우트가 모두 나옵니다.
- **한 번만 컴파일하기.** 템플릿을 고치고 새로 고치면 `compile` 줄이 생기고, 다음 요청에서는 사라집니다.

## 두 실행 비교하기

[플레이그라운드](https://jiwon.io/structural-php/ko/)에는 *비교* 탭이 있습니다. 요청을 보내고 코드를 고친 다음 같은 요청을 다시 보내면, 두 실행의 단계를 나란히 맞춰 사라진 것과 새로 생긴 것을 표시합니다. `src/Application.php`에서 `SecurityHeaders`를 빼거나 미들웨어 두 개의 순서를 바꿔 보세요.

## 동작 원리

`Tracer::span()`은 클로저를 실행하며 시간을 재고, 시작할 때 어떤 span이 실행 중이었는지 기억합니다. 이 "실행 중인 span" 스택만 있으면 납작한 호출 기록이 트리가 됩니다.

흥미로운 문제는, 프레임워크를 추적 코드로 채우지 않고 어떻게 곳곳에서 `span()`을 부르느냐입니다. 여기서는 바꿔 끼우기로 풉니다. 추적하는 부품은 메서드 하나를 재정의한 하위 클래스입니다.

| 부품 | 하위 클래스 | 재정의한 메서드 |
| --- | --- | --- |
| `Container` | `TracingContainer` | `get()`, `call()` |
| `Pipeline` | `TracingPipeline` | `enter()` |
| `Routes` | `TracingRoutes` | `match()` |
| `View` | `TracingView` | `evaluate()`, `compile()` |
| `PDO` | `TracingPdo`, `TracingStatement` | `exec()`, `query()`, `execute()` 등 |
| `Kernel` | `TracingKernel` | `handle()` |

`DebugTools`가 이들을 만들고, 디버그 모드일 때 `Application::create()`가 가져다 씁니다. 다른 코드는 아무것도 모릅니다. 컨트롤러는 `View`를 요청했는데 `TracingView`를 받습니다. 의존성 주입이 실제로 주는 이득이 이것입니다. 필요한 객체를 스스로 만들지 않는 클래스에는 다른 객체를 줄 수 있습니다.

## 오류 화면

디버그 모드에서는 `HandleErrors` 안쪽에 `ShowErrors`가 들어가, 예상하지 못한 예외의 메시지와 그 줄 주변의 코드, 거기까지 온 호출을 보여 줍니다. 컴파일된 템플릿은 줄 번호가 그대로이므로 템플릿의 오류는 `.tpl` 파일을 가리킵니다. `HttpException`은 그대로 지나갑니다. 404는 실수가 아니라 응답이기 때문입니다.

디버그 모드가 아니면 문제가 생겼다는 사실만 알립니다. 브라우저에는 작은 화면을, 다른 클라이언트에는 JSON을 보냅니다.

## 운영 환경에서는 쓰지 마세요

기록에는 요청 입력값, SQL, 그 값이 들어 있습니다. 그래서 디버그 모드는 PHP 개발 서버에서만 기본으로 켜지고, 다른 곳에서는 `APP_DEBUG`나 `[APP] DEBUG`로 정합니다. 이름이 비밀번호나 토큰처럼 보이는 입력값은 가리지만 SQL의 값은 가리지 않습니다. `.runtime/traces/`에 최근 기록 30개를 보관합니다.

## 실무용 도구에 더 있는 것

일부 요청만 기록하는 샘플링, 여러 서비스를 거치는 요청을 잇는 추적 번호(`traceparent`), OpenTelemetry 같은 수집기로 내보내기, 접근 제어가 있습니다.
