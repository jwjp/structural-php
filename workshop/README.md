# Workshop: build it yourself

Reading a container is one thing; writing one is how it sticks. Each lesson starts with an almost empty class and adds one requirement at a time. A checker tells you what the next step is and what is still wrong.

You can do the lessons [in your browser](https://jiwon.io/structural-php/#workshop) or on your computer:

```bash
php bin/workshop      # list the lessons and your progress
php bin/workshop 1    # start or continue lesson 1
php bin/workshop 1 --lang=ko    # the same in Korean
```

The first run creates your file in `workshop/my/`, which Git ignores. Edit it, run the command again, and repeat until all steps pass. To start over, delete the file.

| Lesson | You build | Steps |
| --- | --- | --- |
| 1 | A dependency injection container with autowiring | 7 |
| 2 | A middleware pipeline | 5 |
| 3 | A router with placeholders | 5 |
| 4 | A template compiler | 6 |
| 5 | A safe query builder | 6 |
| 6 | A migration runner with batches and rollback | 6 |
| 7 | An error handler | 7 |
| 8 | Login sessions and CSRF protection | 6 |

The lessons do not depend on each other. You need PHP 8.2 and nothing else: no Composer, no database.

Every lesson ends by pointing at two things to compare with: `solution.php`, a short reference version, and the class the framework really uses, which handles more cases. The framework has no sessions, so lesson 8 points at another project.

## Run the framework with your classes

Five of your classes can take the place of the ones in the framework: the container, the pipeline, the router, the template compiler and the error handler.

```bash
php bin/workshop run        # every lesson you have finished
php bin/workshop run 1 3    # only your container and your router
```

This starts the sample application at `http://127.0.0.1:8000`. Send a request, then look at `/_trace`: those steps now go through your code. In the browser, finish a lesson and press *Run the framework with my ...*. The *Compare* tab then shows whether the framework still takes the same steps.

Your classes do less than the framework's own, so each of these lessons has an `adapter.php`: a class with the framework's name and methods that hands the work over to yours. For example, lesson 2 passes texts around while the framework passes `Request` and `Response` objects. The adapter gives your pipeline numbered tickets instead and fetches the object when a layer runs. `workshop/parts.php` loads the adapters in place of the originals, and nothing in `system/` knows about it.

`tests/parts.php` sends the same requests to the framework with and without the solutions and expects the same answers and the same steps.

## How the checker works

`bin/workshop` starts `workshop/check.php` as a separate process, which loads `lesson.php` and your file, runs the steps in order and prints JSON. An endless loop or a fatal error in your code therefore ends the check, not the tool.

To add a lesson, create a directory with `lesson.php`, `start.php`, `solution.php` and the Korean texts in `ko.php`. `composer test:workshop` makes sure that the solution passes, the starting file does not, and no translation is missing.
