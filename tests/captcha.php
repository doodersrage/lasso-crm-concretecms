<?php

/**
 * Both public forms must refuse a post without a valid captcha before
 * anything is sent to Lasso. Runs the real block controllers against small
 * stand-ins for Concrete: php tests/captcha.php
 */

declare(strict_types=1);

namespace {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
}

namespace Concrete\Core\Block {
    class BlockController
    {
        public $app;
        public $bID = 7;
        public $sets = [];
        public function set($key, $value) { $this->sets[$key] = $value; }
        public function requireAsset(...$args) {}
        public function buildRedirect($url) { return 'redirect:' . $url; }
    }
}

namespace Concrete\Core\Error\ErrorList {
    class ErrorList
    {
        public $list = [];
        public function add($error) { $this->list[] = $error; }
        public function has() { return $this->list !== []; }
    }
}

namespace Concrete\Core\Http {
    class Request
    {
        public $request;
        public $cookies;
        public function __construct(array $post) { $this->request = new Bag($post); $this->cookies = new Bag([]); }
    }
    class Bag
    {
        private $values;
        public function __construct(array $values) { $this->values = $values; }
        public function get($key) { return $this->values[$key] ?? null; }
    }
}

namespace Concrete\Core\Validation\CSRF {
    class Token
    {
        public function validate($action) { return true; }
        public function getErrorMessage() { return 'token'; }
    }
}

namespace Concrete\Core\Captcha {
    interface CaptchaInterface
    {
        public function label();
        public function display();
        public function showInput();
        public function check();
    }
}

namespace Concrete\Package\LassoCrm\Lasso {
    class ApiClient
    {
        public $sent = [];
        public function createRegistrant($payload, $key) { $this->sent[] = $payload; return ['success' => true, 'data' => ['id' => 1]]; }
        public function createRegistrantAppointment($id, $payload, $key) { $this->sent[] = $payload; return ['success' => true]; }
    }
    class ConnectionConfig { public function resolveApiKey($key) { return 'key'; } }
    class QuestionAnswerParser { public function parse($text) { return []; } }
    class RegistrantPayloadBuilder { public function build(array $data, ...$rest) { return $data; } }
    class SubmissionValidator
    {
        public function validate(array $data) { return $this->validateContact($data); }
        public function validateContact(array $data)
        {
            $errors = new \Concrete\Core\Error\ErrorList\ErrorList();
            if ($data['email'] === '') {
                $errors->add('email');
            }

            return $errors;
        }
    }
}

namespace {
    define('C5_EXECUTE', true);
    function t($text, ...$args) { return $args ? vsprintf($text, $args) : $text; }

    $root = dirname(__DIR__);
    require $root . '/src/Data/UsStates.php';
    require $root . '/src/Lasso/CaptchaCheck.php';
    require $root . '/blocks/lasso_forms/controller.php';
    require $root . '/blocks/lasso_appointments/controller.php';

    use Concrete\Core\Captcha\CaptchaInterface;
    use Concrete\Package\LassoCrm\Lasso\ApiClient;
    use Concrete\Package\LassoCrm\Lasso\CaptchaCheck;

    class TestCaptcha implements CaptchaInterface
    {
        public $valid = false;
        public function label() { return 'Are you a person?'; }
        public function display() { echo '[picture]'; }
        public function showInput() { echo '[input]'; }
        public function check() { return $this->valid; }
    }

    class TestApp
    {
        public $made = [];
        public function make($name)
        {
            if ($name === 'token') {
                $name = Concrete\Core\Validation\CSRF\Token::class;
            }

            return $this->made[$name] ?? new $name();
        }
    }

    $failed = 0;
    function check(string $name, bool $ok): void
    {
        global $failed;
        $failed += $ok ? 0 : 1;
        echo ($ok ? 'ok    ' : 'FAIL  ') . $name . "\n";
    }

    $post = ['firstName' => 'A', 'lastName' => 'B', 'email' => 'a@example.com', 'postalCode' => '23451', 'preferredDate' => '2027-01-05'];
    $forms = [
        'form' => Concrete\Package\LassoCrm\Block\LassoForms\Controller::class,
        'appointments' => Concrete\Package\LassoCrm\Block\LassoAppointments\Controller::class,
    ];
    foreach ($forms as $name => $class) {
        foreach ([false, true] as $valid) {
            $captcha = new TestCaptcha();
            $captcha->valid = $valid;
            $app = new TestApp();
            $app->made = [
                ApiClient::class => new ApiClient(),
                CaptchaCheck::class => new CaptchaCheck($captcha),
                Concrete\Core\Http\Request::class => new Concrete\Core\Http\Request($post),
            ];
            $block = new $class();
            $block->app = $app;
            $block->action_submit(7);
            $sent = count($app->made[ApiClient::class]->sent);
            if ($valid) {
                check($name . ': a valid captcha goes through to Lasso', $sent > 0 && !empty($block->sets['success']));
            } else {
                check($name . ': a wrong captcha sends nothing to Lasso', $sent === 0 && empty($block->sets['success']));
                check($name . ': and the visitor is told, with what they typed kept', $block->sets['errors']->has() && $block->sets['formData']['email'] === 'a@example.com');
            }
        }
        $view = file_get_contents($root . '/blocks/' . ($name === 'form' ? 'lasso_forms' : 'lasso_appointments') . '/view.php');
        $at = strpos($view, 'CaptchaCheck::class)->render()');
        check($name . ': the captcha is inside the form', $at !== false && $at > strpos($view, '<form') && $at < strpos($view, '</form>'));
    }
    $level = ob_get_level();
    $html = (new CaptchaCheck(new TestCaptcha()))->render();
    check('the label, picture and input are shown', strpos($html, 'Are you a person?') < strpos($html, '[picture]') && strpos($html, '[picture]') < strpos($html, '[input]') && ob_get_level() === $level);

    echo $failed ? "$failed FAILED\n" : "All passed\n";
    exit($failed ? 1 : 0);
}
