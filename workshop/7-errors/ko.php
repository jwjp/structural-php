<?php

return [
    'title' => '오류 처리',
    'goal' => '모든 실패에 답하고, 클라이언트에는 도움이 되는 것만, 나머지는 로그에 알립니다.',
    'steps' => [
        [
            '실패하지 않을 때',
            'handle($action)은 글을 돌려주는 $action()을 호출하고, [200, 그 글]을 돌려줍니다.',
            'return [200, $action()];',
        ],
        [
            '자세한 내용은 감추기',
            '$action이 예외를 던지면 [500, "Internal Server Error"]를 돌려주세요. 메시지에는 비밀번호나 경로가 있을 수 있으므로 답에 넣으면 안 됩니다.',
            'try { ... } catch (\Exception $exception) { ... }',
        ],
        [
            '로그에 알리기',
            '아무도 보지 못한 문제는 아무도 고칠 수 없습니다. 실패할 때마다 예외의 클래스와 메시지가 담긴 한 줄로 $log 함수를 한 번 호출하세요. 문제가 없으면 아무것도 남기지 않습니다.',
            '($this->log)($exception::class . ": " . $exception->getMessage()). $this->log를 감싼 괄호가 꼭 필요합니다.',
        ],
        [
            '예외가 전부는 아니다',
            'null의 메서드를 부르거나 잘못된 타입을 넘기면 \Error가 발생합니다. \Exception이 아닙니다. 똑같이 처리하세요.',
            '둘 다 \Throwable을 구현합니다.',
        ],
        [
            '클라이언트에게 보여 줄 오류',
            'throw new HttpError(404, "There is no book 7")은 클라이언트에게 하는 말입니다. [404, "There is no book 7"]을 돌려주세요. 결함이 아니므로 로그에는 남기지 않습니다.',
            '특별한 클래스를 먼저 잡으세요. catch (HttpError $error) 다음에 catch (\Throwable $exception)입니다.',
        ],
        [
            '경고도 실패다',
            '배열에 없는 키를 읽으면 PHP는 경고만 하고 null로 계속합니다. $action이 실행되는 동안 경고를 예외로 바꾸고, 끝나면 이전 핸들러로 되돌리세요. @로 막은 경고는 그대로 조용해야 합니다.',
            'set_error_handler()에 넘긴 함수에서 new \ErrorException($message, 0, $severity, $file, $line)을 던지고, finally에서 restore_error_handler()를 부르세요. @를 위해서는 (error_reporting() & $severity)가 0일 때 true를 돌려주세요.',
        ],
        [
            '반쪽짜리 페이지 막기',
            '$action은 실패하기 전에 무언가 출력했을 수 있습니다. 오류만 답이 되도록 그 글을 버리세요. 성공했다면 평소처럼 출력합니다.',
            '호출하기 전에 ob_start()를 부르세요. 그 뒤 ob_end_flush()는 글을 출력하고, ob_end_clean()은 버립니다.',
        ],
    ],
    'messages' => [
        'The answer' => '답',
        'Number of log lines' => '로그의 줄 수',
        'The line must contain the class and the message. It was' => '로그에 클래스와 메시지가 있어야 합니다. 받은 줄',
        'The log without a failure' => '실패하지 않았을 때의 로그',
        'The log' => '로그',
        'The answer after a warning' => '경고가 난 뒤의 답',
        'A silenced warning' => '@로 막은 경고',
        'The previous handler must be back afterwards' => '끝나면 이전 핸들러로 돌아와야 합니다',
        'Every ob_start() needs an end' => 'ob_start()마다 끝이 있어야 합니다',
        'What is printed before a failure' => '실패하기 전에 출력된 것',
        'What is printed before an error for the client' => '클라이언트용 오류 전에 출력된 것',
        'What is printed without a failure' => '실패하지 않았을 때 출력된 것',
    ],
];
