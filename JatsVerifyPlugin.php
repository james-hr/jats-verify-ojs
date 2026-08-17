<?php

namespace APP\plugins\generic\jatsVerify;

use APP\core\Application;
use APP\facades\Repo;
use APP\notification\Notification;
use APP\notification\NotificationManager;
use APP\template\TemplateManager;
use PKP\core\JSONMessage;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\db\DAORegistry;

class JatsVerifyPlugin extends GenericPlugin
{
    public function register($category, $path, $mainContextId = null)
    {
        $registered = parent::register($category, $path, $mainContextId);
        if ($registered && $this->getEnabled($mainContextId)) {
            Hook::add('Publication::validatePublish', [$this, 'validateBeforePublish']);
        }
        return $registered;
    }

    public function getDisplayName()
    {
        return __('plugins.generic.jatsVerify.displayName');
    }

    public function getDescription()
    {
        return __('plugins.generic.jatsVerify.description');
    }

    public function getActions($request, $actionArgs)
    {
        $actions = parent::getActions($request, $actionArgs);
        if (!$this->getEnabled()) {
            return $actions;
        }
        array_unshift($actions, new LinkAction(
            'settings',
            new AjaxModal(
                $request->getRouter()->url($request, null, null, 'manage', null, [
                    'verb' => 'settings',
                    'plugin' => $this->getName(),
                    'category' => 'generic',
                ]),
                $this->getDisplayName()
            ),
            __('manager.plugins.settings')
        ));
        return $actions;
    }

    public function manage($args, $request)
    {
        if ($request->getUserVar('verb') !== 'settings') {
            return parent::manage($args, $request);
        }
        $form = new JatsVerifySettingsForm($this);
        if (!$request->getUserVar('save')) {
            $form->initData();
            return new JSONMessage(true, $form->fetch($request));
        }
        $form->readInputData();
        if ($form->validate()) {
            $form->execute();
            return new JSONMessage(true);
        }
        return new JSONMessage(true, $form->fetch($request));
    }

    public function validateBeforePublish($hookName, $params)
    {
        $errors = &$params[0];
        $publication = $params[1];
        $submission = $params[2];
        $contextId = (int) $submission->getData('contextId');
        $apiKey = trim((string) $this->getSetting($contextId, 'apiKey'));
        if ($apiKey === '') {
            return false;
        }

        try {
            $genreDao = DAORegistry::getDAO('GenreDAO');
            $genres = $genreDao->getEnabledByContextId($contextId)->toArray();
            $jatsFile = Repo::jats()->getJatsFile($publication->getId(), $submission->getId(), $genres);
            $xml = $jatsFile?->jatsContent;
            if (!is_string($xml) || $xml === '') {
                $errors['jatsVerify'] = __('plugins.generic.jatsVerify.noJats');
                return false;
            }
            $result = $this->inspect($apiKey, $xml);
            if (($result['passed'] ?? false) !== true) {
                $messages = [];
                foreach (($result['findings'] ?? []) as $finding) {
                    if (($finding['severity'] ?? '') === 'error' && isset($finding['message'])) {
                        $messages[] = (string) $finding['message'];
                    }
                    if (count($messages) >= 3) {
                        break;
                    }
                }
                $errors['jatsVerify'] = __('plugins.generic.jatsVerify.failed') . ($messages ? ' ' . implode(' ', $messages) : '');
            }
        } catch (\Throwable $exception) {
            $errors['jatsVerify'] = __('plugins.generic.jatsVerify.unavailable');
        }
        return false;
    }

    private function inspect(string $apiKey, string $xml): array
    {
        $boundary = 'jatsverify' . bin2hex(random_bytes(12));
        $profile = json_encode([
            'name' => 'OJS XML-only release gate',
            'fail_on' => 'error',
            'severity_overrides' => ['asset.unresolved' => 'warning'],
        ], JSON_THROW_ON_ERROR);
        $parts = [
            $this->multipartPart($boundary, 'xml', $xml, 'article.xml', 'application/xml'),
            $this->multipartPart($boundary, 'profile', $profile, 'ojs-profile.json', 'application/json'),
            "--{$boundary}\r\nContent-Disposition: form-data; name=\"fail_on\"\r\n\r\nerror\r\n",
            "--{$boundary}--\r\n",
        ];
        $curl = curl_init('https://jatsverify.com/api/v1/inspect');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => implode('', $parts),
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: multipart/form-data; boundary=' . $boundary,
                'X-API-Key: ' . $apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 60,
        ]);
        $body = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($curl);
        curl_close($curl);
        if (!is_string($body) || $status !== 200) {
            throw new \RuntimeException($curlError ?: 'JATS Verify returned HTTP ' . $status);
        }
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \RuntimeException('JATS Verify returned an invalid response');
        }
        return $decoded;
    }

    private function multipartPart(string $boundary, string $name, string $content, string $filename, string $type): string
    {
        return "--{$boundary}\r\n"
            . "Content-Disposition: form-data; name=\"{$name}\"; filename=\"{$filename}\"\r\n"
            . "Content-Type: {$type}\r\n\r\n{$content}\r\n";
    }
}

class JatsVerifySettingsForm extends Form
{
    public function __construct(private JatsVerifyPlugin $plugin)
    {
        parent::__construct($plugin->getTemplateResource('settings.tpl'));
        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    public function initData()
    {
        $context = Application::get()->getRequest()->getContext();
        $this->setData('apiKey', $this->plugin->getSetting($context->getId(), 'apiKey'));
        parent::initData();
    }

    public function readInputData()
    {
        $this->readUserVars(['apiKey']);
        parent::readInputData();
    }

    public function fetch($request, $template = null, $display = false)
    {
        TemplateManager::getManager($request)->assign('pluginName', $this->plugin->getName());
        return parent::fetch($request, $template, $display);
    }

    public function execute(...$functionArgs)
    {
        $request = Application::get()->getRequest();
        $this->plugin->updateSetting($request->getContext()->getId(), 'apiKey', trim((string) $this->getData('apiKey')));
        (new NotificationManager())->createTrivialNotification(
            $request->getUser()->getId(),
            Notification::NOTIFICATION_TYPE_SUCCESS,
            ['contents' => __('common.changesSaved')]
        );
        return parent::execute(...$functionArgs);
    }
}

if (!PKP_STRICT_MODE) {
    class_alias('\APP\plugins\generic\jatsVerify\JatsVerifyPlugin', '\JatsVerifyPlugin');
}
