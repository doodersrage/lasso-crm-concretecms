<?php

namespace Concrete\Package\LassoCrm\Lasso;

defined('C5_EXECUTE') or die('Access Denied.');

use Concrete\Core\Captcha\CaptchaInterface;
use Concrete\Core\Error\ErrorList\ErrorList;

/**
 * The site's active captcha (System & Settings > Permissions > Captcha), for
 * the public forms that create leads in Lasso.
 */
class CaptchaCheck
{
    /** @var CaptchaInterface */
    private $captcha;

    public function __construct(CaptchaInterface $captcha)
    {
        $this->captcha = $captcha;
    }

    public function validate(ErrorList $errors): void
    {
        if (!$this->captcha->check()) {
            $errors->add(t('Incorrect code entered in the captcha. Please try again.'));
        }
    }

    /** The captcha's label, picture and input, for a form. */
    public function render(): string
    {
        ob_start();
        try {
            echo '<div class="mb-3 captcha">';
            // Concrete's own captcha prints its label, others return it.
            $label = $this->captcha->label();
            if (!empty($label)) {
                echo '<label class="form-label">' . $label . '</label>';
            }
            echo '<div>';
            $this->captcha->display();
            echo '</div><div>';
            $this->captcha->showInput();
            echo '</div></div>';

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
