# 의존성 주입 컨테이너

[English](../container.md) · 코드: [`system/Container.php`](../../system/Container.php) · 테스트: [`tests/container.php`](../../tests/container.php)

## 무엇이 문제였나

컨테이너가 없을 때는 샘플 컨트롤러가 서비스를 직접 만들고, 서비스는 모델을 직접 만들고, 모델은 `.ini`를 읽어 PDO 연결을 따로 열었습니다.

```php
protected function service(): SampleService {
    return new SampleService();          // new SampleModel()을 부르고, 그것이 다시 new PDO(...)를 부릅니다
}
```

클래스마다 자기가 쓸 객체를 어디서 가져올지 스스로 정한 셈입니다. 테스트에서 모델을 바꾸려면 상속을 해야 했고, 한 요청에서 모델 두 개를 쓰면 연결도 두 개가 열렸습니다.

주입을 쓰면 클래스는 무엇이 필요한지 *선언*만 합니다.

```php
class SampleController {
    public function __construct(private readonly SampleService $service) {}
}
```

그러면 누군가는 객체들을 만들어 이어 주어야 합니다. 그 일을 컨테이너가 합니다.

## 서비스 등록하기

```php
$container = new Container();
$container->instance(Ini::class, new Ini());                         // 이미 만든 객체
$container->singleton(PDO::class, fn (Container $c) => Database::connect(...)); // 한 번 만들어 함께 씁니다
$container->bind('report', fn (Container $c) => new Report(...));    // get()을 부를 때마다 새로 만듭니다
```

대부분의 클래스는 등록할 필요가 없습니다. `src/Application.php`는 컨테이너가 짐작할 수 없는 것만 등록합니다. 설정, 데이터베이스 연결, 템플릿 엔진, 라우트 표입니다.

## 자동으로 이어 주기(autowiring)

등록하지 않은 `SampleController`를 `get(SampleController::class)`로 요청하면 이렇게 진행됩니다.

1. `ReflectionClass`로 생성자를 읽습니다. 매개변수는 `SampleService $service` 하나입니다.
2. `SampleService`는 클래스이므로 컨테이너가 `get(SampleService::class)`를 다시 부릅니다.
3. 그 생성자에는 `SampleModel`이 필요하고, 부모 클래스의 생성자는 `__construct(?PDO $pdo = null)`입니다.
4. `PDO`는 싱글턴으로 등록되어 있으므로 함께 쓰는 연결이 들어갑니다.

매개변수에 넣을 값은 아래 규칙을 위에서부터 차례로 적용해 정합니다(`Container::argument()`).

| 규칙 | 예 |
| --- | --- |
| 이름으로 넘긴 값이 가장 먼저입니다 | `make(Foo::class, ['limit' => 5])` |
| 등록된 클래스 타입이면 주입합니다 | `?PDO $pdo = null`에 함께 쓰는 PDO가 들어갑니다 |
| 가변 매개변수는 이름으로 넘기지 않으면 비워 둡니다 | `Listener ...$listeners` |
| 그 밖에 기본값이 있으면 그대로 둡니다 | `int $limit = 10`, `?Logger $logger = null` |
| 그 밖에 만들 수 있는 클래스면 만듭니다 | `SampleService $service` |
| 그 밖에 `null`을 받을 수 있으면 `null`입니다 | `?Clock $clock` |
| 모두 아니면 매개변수 이름을 알리며 실패합니다 | `string $name` |

기본값을 그대로 두는 것은 의도한 선택입니다. 선택적인 의존성은 등록했을 때만 채웁니다. 컨테이너는 추측하지 않습니다.

## 메서드 주입

`call()`은 같은 규칙을 함수나 메서드에 적용합니다. 커널은 이것으로 컨트롤러 메서드를 부르면서 라우트 매개변수를 이름으로 넘깁니다.

```php
// 라우트 /foo/{fooId}
public function updateFoo(string $fooId, Request $request): array
//                        ^ URL에서 온 값  ^ 컨테이너에서 온 객체
```

## 만나게 될 오류

- `Cannot resolve parameter $clock of Report::__construct(): Clock is an interface or abstract class. Bind a concrete class to it.` — 인터페이스나 추상 클래스이므로 어떤 클래스를 쓸지 등록해야 합니다.
- `Cannot resolve parameter $name of Greeting::__construct(). Give it a class type, a default value, or pass it by name.` — 클래스 타입이나 기본값을 주거나, 값을 이름으로 넘겨야 합니다.
- `Circular dependency: A -> B -> A` — 컨테이너는 지금 만들고 있는 클래스를 스택에 적어 둡니다(`guard()`). 그래서 서로를 필요로 하면 스택이 넘칠 때까지 돌지 않고 바로 실패합니다. `A`의 팩토리 안에서 `make(A::class, [...])`를 부르는 것은 괜찮습니다. 팩토리를 실행하는 일과 클래스를 만드는 일은 서로 다른 단계로 기록되기 때문입니다.

## 실무용 컨테이너에 더 있는 것

인터페이스와 클래스를 잇는 별칭과 태그, 상황별 등록("X에는 `Mailer`를, Y에는 `FakeMailer`를"), 요청마다 리플렉션을 쓰는 대신 미리 컴파일해 두는 기능, 지연 프록시, "공유"와 "매번 새로" 말고 다른 수명, 그리고 PSR-11 `ContainerInterface`가 있습니다.
