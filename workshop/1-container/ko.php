<?php

return [
    'title' => '의존성 주입 컨테이너',
    'goal' => '생성자가 요구하는 것까지 모두 갖춰서 객체를 만듭니다.',
    'steps' => [
        [
            '클래스 이름으로 객체 만들기',
            'get(Engine::class)가 새 Engine을 돌려줍니다. Engine에는 생성자가 없습니다.',
            'PHP에서는 $id가 클래스 이름이 담긴 문자열이면 "new $id()"로 객체를 만들 수 있습니다.',
        ],
        [
            '생성자를 읽고 필요한 것 만들기',
            'Car의 생성자는 __construct(Engine $engine)입니다. get(Car::class)가 이것을 알아보고 Engine을 넣어 줘야 합니다.',
            '(new ReflectionClass($id))->getConstructor()는 null이거나 getParameters()를 가진 객체입니다. 매개변수마다 $parameter->getType()->getName()이 만들어야 할 클래스입니다. $this->get()으로 만들면 몇 단계든 이어집니다.',
        ],
        [
            '기본값 지키기',
            'Driver의 생성자는 __construct(Car $car, int $age = 30)입니다. int는 만들 수 없지만 기본값이 있습니다.',
            '타입을 보기 전에 $parameter->isDefaultValueAvailable()과 getDefaultValue()를 확인하세요.',
        ],
        [
            '애플리케이션이 정하게 하기',
            '인터페이스 Paint는 그대로 만들 수 없습니다. bind(Paint::class, $factory)는 함수를 저장하고, get()은 컨테이너를 넘기며 그 함수를 호출합니다.',
            '함수를 id별로 배열에 보관하고, get()에서 가장 먼저 찾아보세요.',
        ],
        [
            '객체 하나를 함께 쓰기',
            'singleton($id, $factory)은 bind()와 같지만 함수를 한 번만 실행하고 모두에게 같은 객체를 줍니다. 데이터베이스 연결이 대표적인 예입니다.',
            '함수의 결과를 두 번째 배열에 저장하고, 거기부터 찾아보세요.',
        ],
        [
            '도움이 되는 메시지로 실패하기',
            'NumberPlate에는 기본값이 없는 string $text가 필요합니다. 메시지에 "text"와 "NumberPlate"가 들어 있는 예외를 던지세요.',
            'string, int 같은 타입에서는 $parameter->getType()->isBuiltin()이 true입니다.',
        ],
        [
            '순환 알아채기',
            'Chicken에는 Egg가, Egg에는 Chicken이 필요합니다. PHP가 포기할 때까지 재귀하지 말고, 메시지에 "Chicken"과 "Egg"가 들어 있는 예외를 던지세요.',
            '지금 만들고 있는 id를 목록으로 보관하세요. get()이 이미 목록에 있는 id를 요청받으면 순환입니다. 다 만들면 목록에서 빼고, 예외가 났을 때도 빼야 합니다(finally).',
        ],
    ],
    'messages' => [
        'get(Engine::class) must return an Engine' => 'get(Engine::class)는 Engine을 돌려줘야 합니다',
        'The car must have an engine' => '자동차에 엔진이 있어야 합니다',
        'The age must keep its default' => '나이는 기본값이어야 합니다',
        'The bound factory must be used for constructor parameters too' => 'bind()로 등록한 함수를 생성자 매개변수에도 써야 합니다',
        'bind() must run the factory on every get(); the same object was returned twice' => 'bind()로 등록한 함수는 get()을 부를 때마다 실행해야 합니다. 같은 객체가 두 번 나왔습니다',
        'The factory must not run before somebody asks' => '누군가 요청하기 전에는 함수를 실행하면 안 됩니다',
        'Both cars must share the engine' => '두 자동차가 같은 엔진을 써야 합니다',
        'Number of times the factory ran' => '함수가 실행된 횟수',
        'A plain string cannot be guessed' => '평범한 문자열은 짐작해서 넣을 수 없습니다',
        'The message must name the parameter and the class. It was' => '메시지에 매개변수와 클래스 이름이 있어야 합니다. 받은 메시지',
        'Chicken and Egg need each other' => 'Chicken과 Egg가 서로를 필요로 합니다',
        'The message must show the circle. It was' => '메시지에 순환이 드러나야 합니다. 받은 메시지',
        'After the failure, the container must still work' => '실패한 뒤에도 컨테이너는 계속 동작해야 합니다',
    ],
];
