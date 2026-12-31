# 마이그레이션

[English](../migrations.md) · 코드: [`system/Database/Migrator.php`](../../system/Database/Migrator.php), [`Schema.php`](../../system/Database/Schema.php), [`bin/migrate`](../../bin/migrate) · 테스트: [`tests/database.php`](../../tests/database.php)

## 왜 필요한가

`schema.sql` 하나로는 최종 모습은 알 수 있어도 거기까지 가는 방법은 알 수 없습니다. 이미 데이터베이스가 있다면, 컬럼 하나를 추가할 때마다 컴퓨터마다 `ALTER TABLE`을 손으로 실행하고 어디에서 실행했는지 기억해야 합니다. 마이그레이션은 변경마다 파일을 하나씩 두고, 데이터베이스마다 어떤 파일을 적용했는지 기록합니다.

## 명령

```bash
php bin/migrate status                      # 파일마다 pending(대기) 또는 batch N
php bin/migrate migrate                     # 대기 중인 파일을 한 묶음으로 모두 실행
php bin/migrate rollback                    # 마지막 묶음 되돌리기
php bin/migrate rollback 2                  # 마지막 두 묶음 되돌리기
php bin/migrate make "add email to users"   # database/migrations/2026_..._add_email_to_users.php 만들기
```

`composer migrate -- <명령>`도 같습니다. 연결 정보는 `.ini`나 `DB_*` 환경 변수에서 읽습니다.

## 마이그레이션 파일

```php
return new class implements Migration {
    public function up(PDO $pdo): void {
        (new Schema($pdo))->addColumns('foo', fn (Table $table) => $table->boolean('pinned')->default(false));
    }

    public function down(PDO $pdo): void {
        (new Schema($pdo))->dropColumn('foo', 'pinned');
    }
};
```

마이그레이션은 평범한 `PDO` 연결을 받으므로 `$pdo->exec('ALTER TABLE ...')`를 써도 됩니다.

`down()`은 `up()`을 정확히 되돌려야 합니다. 여럿이 쓰는 데이터베이스에서 이미 실행한 마이그레이션은 고치지 말고 새로 만드세요.

## 스키마 빌더

MySQL과 SQLite는 세부가 다릅니다. 한쪽은 `BIGINT UNSIGNED AUTO_INCREMENT`, 다른 쪽은 `INTEGER PRIMARY KEY AUTOINCREMENT`를 쓰고, 인덱스도 한쪽은 `CREATE TABLE` 안에, 다른 쪽은 별도의 `CREATE INDEX` 문에 씁니다. `Schema`를 쓰면 마이그레이션 하나가 양쪽에서 돌아갑니다.

```php
$schema->create('bar', function (Table $table): void {
    $table->id();
    $table->references('foo_id', 'foo');
    $table->string('comment', 150);
    $table->timestamps();
    $table->index('idx_bar_foo', 'foo_id', 'id');
});
```

작은 클래스 세 개로 되어 있습니다. `Table`과 `Column`은 설명을 모아 드라이버에 맞는 SQL 글자로 바꾸기만 합니다. `Schema`는 연결을 알고 있어서 그 글자를 실행합니다. 이렇게 "설명하기"와 "실행하기"를 나누면, SQL을 실행하지 않고 출력만 하는 도구도 만들 수 있습니다.

DDL에는 값을 바인딩할 수 없습니다. 그래서 이름에는 평범한 식별자만 쓸 수 있고, 기본값에는 따옴표를 쓸 수 없습니다.

## 실행기가 하는 일

1. **파일 찾기.** `database/migrations/*.php`를 이름순으로 정렬합니다. 이름이 `YYYY_MM_DD_HHMMSS_`로 시작하므로 이름순이 곧 만든 순서입니다. 이름이 다른 형식인 파일은 조용히 건너뛰지 않고 오류로 알립니다.
2. **`migrations` 표와 비교하기.** 이 표는 처음 쓸 때 만들어지며 파일 이름, 묶음 번호, 실행한 시각을 담습니다. 기록은 있는데 파일이 없으면 오류로 알립니다.
3. **실행하기.** 대기 중인 파일의 `up()`을 이름순으로 실행합니다. `migrate`를 한 번 부르면 한 묶음이고 번호는 `MAX(batch) + 1`입니다. 파일마다 성공하면 바로 기록합니다.
4. **잠그기.** MySQL에서는 `GET_LOCK()`으로 두 번째 `migrate`를 기다리게 하므로, 배포 두 개가 같은 파일을 동시에 실행할 수 없습니다. 프로세스가 죽으면 MySQL이 잠금을 저절로 풉니다.
5. **되돌리기.** 마지막 묶음에 든 파일의 `down()`을 최신 것부터 실행하고 기록을 지웁니다.

## 실패와 트랜잭션

SQLite는 `CREATE`, `ALTER`, `DROP`도 되돌릴 수 있습니다. 그래서 마이그레이션 하나와 `migrations` 표의 기록을 한 트랜잭션으로 묶습니다. 실패하면 아무것도 남지 않습니다.

MySQL은 트랜잭션 안에서도 `CREATE`, `ALTER`, `DROP`을 바로 확정하므로 롤백으로 되돌릴 수 없습니다. 그래서 실행기는 이렇게 합니다.

- 처음 실패한 파일에서 멈춥니다.
- 그 파일은 기록하지 않으므로 다음에 다시 실행됩니다.
- 앞서 성공한 파일의 기록은 남깁니다.
- `Migration <이름> failed during up(): <이유>`라고 알립니다.

실패한 파일이 MySQL에서 오류가 나기 전에 무언가를 바꿨다면(예: `CREATE TABLE` 두 개 중 첫 번째), 그 부분을 손으로 되돌리고 파일을 고친 뒤 `migrate`를 다시 실행하세요. 마이그레이션 하나에 변경을 하나만 담으면 이런 일은 드뭅니다.

## 실무용 도구에 더 있는 것

컬럼 변경과 이름 바꾸기, SQL을 출력만 하는 시험 실행, 오래된 마이그레이션을 스키마 덤프 하나로 합치기, 그리고 PostgreSQL처럼 지원하는 데이터베이스에서의 트랜잭션 DDL이 있습니다.
