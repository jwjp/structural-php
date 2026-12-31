# Workshop: build it yourself

Reading a container is one thing; writing one is how it sticks. Each lesson starts with an almost empty class and adds one requirement at a time. A checker tells you what the next step is and what is still wrong.

You can do the lessons [in your browser](https://jiwon.io/structural-php/#workshop) or on your computer:

```bash
php bin/workshop      # list the lessons and your progress
php bin/workshop 1    # start or continue lesson 1
```

The first run creates your file in `workshop/my/`, which Git ignores. Edit it, run the command again, and repeat until all steps pass. To start over, delete the file.

| Lesson | You build | Steps |
| --- | --- | --- |
| 1 | A dependency injection container with autowiring | 7 |
| 2 | A middleware pipeline | 5 |
| 3 | A router with placeholders | 5 |
| 4 | A template compiler | 6 |
| 5 | A safe query builder | 6 |

The lessons do not depend on each other. You need PHP 8.2 and nothing else: no Composer, no database.

Every lesson ends by pointing at two things to compare with: `solution.php`, a short reference version, and the class the framework really uses, which handles more cases.

## How the checker works

`bin/workshop` starts `workshop/check.php` as a separate process, which loads `lesson.php` and your file, runs the steps in order and prints JSON. An endless loop or a fatal error in your code therefore ends the check, not the tool.

To add a lesson, create a directory with `lesson.php`, `start.php` and `solution.php`. `composer test:workshop` makes sure that the solution passes and the starting file does not.
