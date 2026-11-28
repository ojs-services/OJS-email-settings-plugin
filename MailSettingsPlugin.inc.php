<?php

/**
 * @file plugins/generic/mailSettings/MailSettingsPlugin.inc.php
 *
 * Copyright (c) 2026 OJS Services (ojs-services.com)
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class MailSettingsPlugin
 * @ingroup plugins_generic_mailSettings
 *
 * @brief Mail Settings plugin - manage SMTP/mail settings from the OJS admin panel
 *        without editing config.inc.php
 */

use Illuminate\Database\Capsule\Manager as Capsule;

import('lib.pkp.classes.plugins.GenericPlugin');

class MailSettingsPlugin extends GenericPlugin {

	/** @var array Per-request cache for userHasAccess() results, keyed by "userId:contextId" */
	private $_accessCache = array();

	/** This plugin's locale keys start with this */
	const LOCALE_PREFIX = 'plugins.generic.mailSettings.';

	/** @var bool English fallback already registered in this request */
	private static $_englishFallbackRegistered = false;

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		// Before the "enabled" check: the plugin list shows the name even when off.
		if ($success) {
			$this->_registerEnglishFallback();
		}
		if ($success && $this->getEnabled()) {
			// Hook into mail send to override SMTP settings
			HookRegistry::register('Mail::send', array($this, 'overrideMailSettings'));

			// Register page handler for standalone settings page
			HookRegistry::register('LoadHandler', array($this, 'loadPageHandler'));

			// Add sidebar link for admin/manager
			HookRegistry::register('TemplateManager::display', array($this, 'addSidebarLink'));
		}
		return $success;
	}

	/**
	 * English fallback for this plugin's own texts: in a language the plugin
	 * has no file for (or a key missing from a file it has) OJS 3.3 would
	 * show "##key##". OJS calls this hook only for a key it did not find;
	 * the hook answers only keys with this plugin's prefix, from the English
	 * file read directly. The file is not registered for the language, so
	 * OJS's and other plugins' texts are never touched.
	 */
	private function _registerEnglishFallback() {
		if (self::$_englishFallbackRegistered) return; // the plugin may be set up more than once in a request
		self::$_englishFallbackRegistered = true;
		$this->_refreshLocaleCache();
		$englishPath = $this->getPluginPath() . '/locale/en_US/locale.po';
		HookRegistry::register('PKPLocale::translate', function ($hookName, $args) use ($englishPath) {
			$key = (string) $args[0];
			$locale = (string) $args[2];
			$value =& $args[4];
			if ($locale === 'en_US' || strpos($key, self::LOCALE_PREFIX) !== 0) return false;
			static $english = null;
			if ($english === null) $english = new LocaleFile('en_US', $englishPath);
			$text = $english->isValid() ? $english->translate($key, (array) $args[1]) : null;
			if ($text === null) return false; // not in English either: stays ##key##
			$value = $text;
			return true;
		});
	}

	/**
	 * OJS 3.3 keeps a compiled copy of each locale file (cache/fc-locale-
	 * <md5 of its path>.php) and rebuilds it only when the file is newer
	 * than the copy. Files from a package carry the time the package was
	 * built, so after an upgrade new texts could show as ##key## and changed
	 * texts keep their old wording. A signature of this plugin's locale
	 * files (size and time) is kept; when it changes, only their compiled
	 * copies are removed.
	 */
	private function _refreshLocaleCache() {
		$dir = $this->getPluginPath() . '/locale';
		$files = array();
		foreach ((array) @scandir($dir) as $locale) {
			// The same path string OJS uses (Plugin::getLocaleFilename()), so the same cache name.
			if ($locale !== '.' && $locale !== '..' && is_file("$dir/$locale/locale.po")) $files[] = "$dir/$locale/locale.po";
		}
		$signature = '';
		foreach ($files as $file) $signature .= $file . ':' . filesize($file) . ':' . filemtime($file) . ';';
		$signature = md5($signature);
		import('lib.pkp.classes.cache.CacheManager');
		$cacheDir = CacheManager::getFileCachePath();
		$marker = $cacheDir . DIRECTORY_SEPARATOR . 'mailSettings' . DIRECTORY_SEPARATOR . 'locale-files.txt';
		if (@file_get_contents($marker) === $signature) return;
		foreach ($files as $file) @unlink($cacheDir . DIRECTORY_SEPARATOR . 'fc-locale-' . md5($file) . '.php');
		if (!is_dir(dirname($marker))) @mkdir(dirname($marker), 0775, true);
		@file_put_contents($marker, $signature);
	}

	/**
	 * @copydoc Plugin::getDisplayName()
	 */
	public function getDisplayName() {
		return __('plugins.generic.mailSettings.displayName');
	}

	/**
	 * @copydoc Plugin::getDescription()
	 */
	public function getDescription() {
		return __('plugins.generic.mailSettings.description');
	}

	// =========================================================================
	// PAGE HANDLER ROUTING
	// =========================================================================

	/**
	 * Register the page handler for /mailSettings URL
	 *
	 * @param $hookName string
	 * @param $args array
	 * @return bool
	 */
	public function loadPageHandler($hookName, $args) {
		$page = $args[0];

		if ($page === 'mailSettings') {
			$this->import('MailSettingsHandler');
			define('HANDLER_CLASS', 'MailSettingsHandler');
			return true;
		}

		return false;
	}

	// =========================================================================
	// SIDEBAR LINK (Admin Panel Left Menu)
	// =========================================================================

	/**
	 * Add an "Email Settings" entry to the OJS backend navigation menu.
	 *
	 * The entry is added to the Vue 'menu' state that setupBackendPage()
	 * builds for every backend handler, so it renders exactly like the
	 * core menu items (no icons, no custom styles, native active state)
	 * and appears on all backend pages, including other plugins'
	 * management pages.
	 *
	 * @param $hookName string
	 * @param $args array
	 * @return bool
	 */
	public function addSidebarLink($hookName, $args) {
		$templateMgr = $args[0];

		// Backend detection: the 'menu' state only exists on backend pages.
		// The isset() guard keeps the hook idempotent across the multiple
		// display calls of a single request.
		$menu = $templateMgr->getState('menu');
		if (!is_array($menu) || empty($menu) || isset($menu['mailSettings'])) {
			return false;
		}

		$request = Application::get()->getRequest();
		$context = $request->getContext();
		if (!$context) {
			return false;
		}

		// Component (AJAX) requests use a router without page URLs
		$router = $request->getRouter();
		if (strpos(get_class($router), 'PageRouter') === false) {
			return false;
		}

		$user = $request->getUser();
		if (!$this->userHasAccess($user, $context->getId())) {
			return false;
		}

		$dispatcher = $request->getDispatcher();
		$menu['mailSettings'] = array(
			'name' => __('plugins.generic.mailSettings.sidebar.label'),
			'url' => $dispatcher->url($request, ROUTE_PAGE, null, 'mailSettings'),
			'isCurrent' => ($router->getRequestedPage($request) === 'mailSettings'),
		);
		$templateMgr->setState(array('menu' => $menu));

		return false;
	}

	// =========================================================================
	// SETTINGS LINK (Plugin List)
	// =========================================================================

	/**
	 * @copydoc Plugin::getActions()
	 */
	public function getActions($request, $actionArgs) {
		import('lib.pkp.classes.linkAction.request.RedirectAction');
		$actions = parent::getActions($request, $actionArgs);

		if (!$this->getEnabled()) {
			return $actions;
		}

		$user = $request->getUser();
		$contextId = ($request->getContext()) ? $request->getContext()->getId() : CONTEXT_SITE;

		if ($this->userHasAccess($user, $contextId)) {
			$dispatcher = $request->getDispatcher();
			array_unshift(
				$actions,
				new LinkAction(
					'settings',
					new RedirectAction(
						$dispatcher->url($request, ROUTE_PAGE, null, 'mailSettings')
					),
					__('manager.plugins.settings'),
					null
				)
			);
		}

		return $actions;
	}

	// =========================================================================
	// CORE HOOK: OVERRIDE MAIL SETTINGS
	// =========================================================================

	/**
	 * Hook callback: Override mail sending with custom SMTP settings
	 *
	 * When custom settings are active, this hook takes FULL CONTROL of mail
	 * sending. It creates its own PHPMailer instance, configures it with the
	 * plugin's SMTP settings, sends the email, and returns true to prevent
	 * OJS from sending again with config.inc.php settings.
	 *
	 * @param $hookName string
	 * @param $args array [&$mail, &$recipients, &$subject, &$body, &$headers, &$additionalParams]
	 * @return bool true = we handled it, false = let OJS handle it
	 */
	public function overrideMailSettings($hookName, $args) {
		$mail =& $args[0];

		$request = Application::get()->getRequest();
		$context = $request->getContext();
		$contextId = ($context) ? $context->getId() : CONTEXT_SITE;

		// No request context (CLI/cron scheduled tasks, site-level pages):
		// fall back to the single journal when the installation has exactly
		// one active journal. On multi-journal installations we cannot know
		// which journal the email belongs to, so OJS defaults apply.
		if (!$contextId || $contextId === CONTEXT_SITE) {
			$contextId = $this->_getSingleContextId();
			if (!$contextId) {
				return false;
			}
		}

		$settings = $this->_getEffectiveSettings($contextId);

		// No custom settings active — let OJS handle normally
		if (!$settings) {
			return false;
		}

		// Load PHPMailer
		$phpMailerClass = $this->_loadPhpMailerClass();
		if (!$phpMailerClass) {
			error_log('MailSettings Plugin: PHPMailer class not found, falling back to OJS default.');
			return false;
		}

		try {
			$mailer = new $phpMailerClass(true);

			// Configure mail method
			$this->_configureMailerTransport($mailer, $settings, $contextId);

			// Transfer all mail data from OJS Mail object to PHPMailer
			$this->_transferMailData($mailer, $mail, $settings, $contextId);

			// Send
			$mailer->send();

			// Increment daily mail counter, record last-success timestamp
			$this->_incrementMailCounter($contextId);
			$this->updateSetting($contextId, 'lastMailSuccessAt', (string)time());

			// Return true = we handled it, OJS should not send again
			return true;

		} catch (\Throwable $e) {
			error_log('MailSettings Plugin send failed: ' . $e->getMessage());
			$this->_recordMailError($contextId, $e->getMessage());
			// Fall back to OJS default sending
			return false;
		}
	}

	/**
	 * Persist the most recent send failure so the settings page can show it.
	 *
	 * @param $contextId int
	 * @param $message string
	 */
	private function _recordMailError($contextId, $message) {
		try {
			$this->updateSetting($contextId, 'lastMailError', json_encode(array(
				'message' => substr((string)$message, 0, 500),
				'time' => time(),
			)));
		} catch (Exception $e) {
			// Never let status bookkeeping break the fallback path
			error_log('MailSettings Plugin: could not record last mail error: ' . $e->getMessage());
		}
	}

	/**
	 * Get last-known-good / last-failure mail status for the settings page.
	 *
	 * @param $contextId int
	 * @return array with keys: lastSuccessAt (int|null), lastErrorAt (int|null), lastErrorMessage (string|null)
	 */
	public function getMailStatus($contextId) {
		$lastSuccessAt = $this->getSetting($contextId, 'lastMailSuccessAt');
		$lastError = $this->getSetting($contextId, 'lastMailError');
		$lastErrorAt = null;
		$lastErrorMessage = null;

		if ($lastError) {
			$decoded = json_decode($lastError, true);
			if (is_array($decoded)) {
				$lastErrorMessage = isset($decoded['message']) ? (string)$decoded['message'] : null;
				$lastErrorAt = isset($decoded['time']) ? (int)$decoded['time'] : null;
			}
		}

		return array(
			'lastSuccessAt' => $lastSuccessAt ? (int)$lastSuccessAt : null,
			'lastErrorAt' => $lastErrorAt,
			'lastErrorMessage' => $lastErrorMessage,
		);
	}

	/**
	 * Get the effective mail settings for a given context
	 *
	 * @param $contextId int
	 * @return array|null
	 */
	private function _getEffectiveSettings($contextId) {
		// Only journal-level settings are supported; callers resolve the
		// context (see overrideMailSettings for the CLI/cron fallback).
		if (!$contextId || $contextId === CONTEXT_SITE) {
			return null;
		}

		$journalSettings = $this->loadSettings($contextId);
		if ($journalSettings && $journalSettings['configSource'] === 'custom') {
			return $journalSettings;
		}

		return null;
	}

	/**
	 * Return the id of the only active journal, or null if the installation
	 * has zero or more than one active journal.
	 *
	 * @return int|null
	 */
	private function _getSingleContextId() {
		try {
			$contextDao = Application::getContextDAO();
			$contexts = $contextDao->getAll(true); // enabled contexts only
			$first = $contexts->next();
			if (!$first || $contexts->next()) {
				return null;
			}
			return $first->getId();
		} catch (Exception $e) {
			error_log('MailSettings Plugin: context lookup failed: ' . $e->getMessage());
			return null;
		}
	}

	// =========================================================================
	// PHPMAILER LOADING & CONFIGURATION
	// =========================================================================

	/**
	 * Find and load PHPMailer class
	 *
	 * @return string|null PHPMailer class name or null
	 */
	private function _loadPhpMailerClass() {
		if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
			return 'PHPMailer\PHPMailer\PHPMailer';
		}
		if (class_exists('PHPMailer')) {
			return 'PHPMailer';
		}

		$basePath = Core::getBaseDir();
		$paths = array(
			$basePath . '/lib/pkp/lib/vendor/phpmailer/phpmailer/src/PHPMailer.php',
			$basePath . '/lib/pkp/lib/vendor/phpmailer/phpmailer/src/SMTP.php',
			$basePath . '/lib/pkp/lib/vendor/phpmailer/phpmailer/src/Exception.php',
		);
		foreach ($paths as $path) {
			if (file_exists($path)) require_once($path);
		}
		if (class_exists('PHPMailer\PHPMailer\PHPMailer')) {
			return 'PHPMailer\PHPMailer\PHPMailer';
		}

		return null;
	}

	/**
	 * Configure PHPMailer transport (SMTP, mail, sendmail) from plugin settings
	 *
	 * @param $mailer object PHPMailer instance
	 * @param $settings array Plugin settings
	 * @param $contextId int Used to opportunistically migrate an older password
	 *        encryption format to the current one, and to resolve the secret key
	 * @throws Exception if the stored SMTP password cannot be decrypted — callers
	 *         must not attempt to authenticate with it, so no SMTP connection is
	 *         opened in that case (see MailSettingsDecryptException)
	 */
	private function _configureMailerTransport($mailer, $settings, $contextId) {
		$mailMethod = isset($settings['mailMethod']) ? $settings['mailMethod'] : 'smtp';

		if ($mailMethod === 'smtp') {
			$mailer->isSMTP();
			$mailer->Host = isset($settings['smtpServer']) ? $settings['smtpServer'] : '';
			$mailer->Port = isset($settings['smtpPort']) ? (int)$settings['smtpPort'] : 587;
			$mailer->SMTPAuth = true;
			$mailer->Username = isset($settings['smtpUsername']) ? $settings['smtpUsername'] : '';

			$password = '';
			if (!empty($settings['smtpPassword'])) {
				$password = $this->getDecryptedPassword($contextId, $settings['smtpPassword']);
				if ($password === null) {
					// Never authenticate with an unreadable password — abort before
					// any connection is attempted.
					throw new MailSettingsDecryptException(__('plugins.generic.mailSettings.error.passwordUndecryptable'));
				}
			}
			$mailer->Password = $password;

			$encryption = isset($settings['smtpEncryption']) ? $settings['smtpEncryption'] : 'tls';
			if ($encryption === 'tls') {
				$mailer->SMTPSecure = 'tls';
			} elseif ($encryption === 'ssl') {
				$mailer->SMTPSecure = 'ssl';
			} else {
				$mailer->SMTPSecure = '';
				$mailer->SMTPAutoTLS = false;
			}

			if (!empty($settings['smtpAuthType'])) {
				$mailer->AuthType = $settings['smtpAuthType'];
			}

			if (!empty($settings['suppressCertCheck'])) {
				$mailer->SMTPOptions = array(
					'ssl' => array(
						'verify_peer' => false,
						'verify_peer_name' => false,
						'allow_self_signed' => true,
					)
				);
			}
		} elseif ($mailMethod === 'sendmail') {
			$mailer->isSendmail();
		} else {
			$mailer->isMail();
		}
	}

	/**
	 * Transfer all mail data from OJS Mail object to PHPMailer instance
	 *
	 * Extracts recipients, subject, body, From, Reply-To, CC, BCC, and
	 * attachments from the OJS Mail/MailTemplate object and sets them
	 * on the PHPMailer instance.
	 *
	 * @param $mailer object PHPMailer instance
	 * @param $mail object OJS Mail object
	 * @param $settings array Plugin settings
	 * @param $contextId int Journal the mail is sent for (display-name fallback)
	 */
	private function _transferMailData($mailer, $mail, $settings, $contextId) {
		// Character encoding
		$mailer->CharSet = Config::getVar('i18n', 'client_charset', 'utf-8');

		// ---- FROM ----
		// SMTP servers (Gmail, Yandex, etc.) reject mail when From doesn't match
		// the authenticated account. We use the SMTP username or envelope sender
		// as From, and set the original OJS From as Reply-To so replies go to
		// the right person.
		$originalFrom = $mail->getFrom();
		$originalFromEmail = '';
		$originalFromName = '';
		if (is_array($originalFrom)) {
			$originalFromEmail = isset($originalFrom['email']) ? $originalFrom['email'] : '';
			$originalFromName = isset($originalFrom['name']) ? $originalFrom['name'] : '';
		}

		// Determine the actual From address the SMTP server will accept
		$smtpFrom = '';
		if (!empty($settings['envelopeSender'])) {
			$smtpFrom = $settings['envelopeSender'];
		} elseif (!empty($settings['smtpUsername'])) {
			$smtpFrom = $settings['smtpUsername'];
		}

		if ($smtpFrom) {
			// Use SMTP-compatible From address.
			// Apply the configured DMARC display-name format so the sender name stays
			// consistent (e.g. "Editorial Office") instead of the acting user's name.
			// %n = original sender name, %s = site/journal name. Falls back to the
			// original sender name when Force-DMARC is off or no format is set.
			$displayName = $originalFromName ?: '';
			if (!empty($settings['dmarcCompliant']) && !empty($settings['dmarcDisplayName'])) {
				$siteName = '';
				if (strpos($settings['dmarcDisplayName'], '%s') !== false) {
					if (Config::getVar('general', 'installed')) {
						$site = Application::get()->getRequest()->getSite();
						if ($site) $siteName = trim((string)$site->getLocalizedTitle());
					}
					// Single-journal installs often leave the site title empty,
					// which produced "Name via " — fall back to the journal name.
					if ($siteName === '') {
						$siteName = $this->_getJournalDisplayName($contextId);
					}
				}
				$displayName = str_replace(array('%n', '%s'), array($originalFromName, $siteName), $settings['dmarcDisplayName']);
			}
			$mailer->setFrom($smtpFrom, $displayName);

			// Set original OJS From as Reply-To (so replies go to the right person)
			if ($originalFromEmail && $originalFromEmail !== $smtpFrom) {
				$mailer->addReplyTo($originalFromEmail, $originalFromName);
			}
		} elseif ($originalFromEmail) {
			// No SMTP credentials known, use original From as-is
			$mailer->setFrom($originalFromEmail, $originalFromName);
		} else {
			// Last resort fallback
			$mailer->setFrom('noreply@localhost', '');
		}

		// ---- ENVELOPE SENDER ----
		if (!empty($settings['envelopeSender']) && !empty($settings['forceEnvelopeSender'])) {
			$mailer->Sender = $settings['envelopeSender'];
		} elseif ($smtpFrom) {
			$mailer->Sender = $smtpFrom;
		}

		// ---- RECIPIENTS (To) ----
		$recipients = $mail->getRecipients();
		if (is_array($recipients)) {
			foreach ($recipients as $recipient) {
				$email = isset($recipient['email']) ? $recipient['email'] : '';
				$name = isset($recipient['name']) ? $recipient['name'] : '';
				if ($email) {
					$mailer->addAddress($email, $name);
				}
			}
		}

		// ---- CC ----
		$ccs = $mail->getCcs();
		if (is_array($ccs)) {
			foreach ($ccs as $cc) {
				$email = isset($cc['email']) ? $cc['email'] : '';
				$name = isset($cc['name']) ? $cc['name'] : '';
				if ($email) {
					$mailer->addCC($email, $name);
				}
			}
		}

		// ---- BCC ----
		$bccs = $mail->getBccs();
		if (is_array($bccs)) {
			foreach ($bccs as $bcc) {
				$email = isset($bcc['email']) ? $bcc['email'] : '';
				$name = isset($bcc['name']) ? $bcc['name'] : '';
				if ($email) {
					$mailer->addBCC($email, $name);
				}
			}
		}

		// ---- REPLY-TO ----
		// Note: We may have already set the original OJS From as Reply-To above.
		// Only add additional Reply-To addresses from the mail object.
		if (method_exists($mail, 'getReplyTo')) {
			$replyTos = $mail->getReplyTo();
			if (is_array($replyTos)) {
				foreach ($replyTos as $replyTo) {
					$email = isset($replyTo['email']) ? $replyTo['email'] : '';
					$name = isset($replyTo['name']) ? $replyTo['name'] : '';
					if ($email && $email !== $originalFromEmail) {
						$mailer->addReplyTo($email, $name);
					}
				}
			}
		}

		// ---- SUBJECT ----
		$mailer->Subject = $mail->getSubject();

		// ---- BODY ----
		$body = $mail->getBody();
		$contentType = method_exists($mail, 'getContentType') ? $mail->getContentType() : null;

		// Detect HTML by looking for an actual tag, so plain-text bodies that
		// merely contain "<" (e.g. "Editor <editor@example.com>") stay plain.
		if ($contentType === 'text/html' || preg_match('/<\/?[a-z][a-z0-9]*(\s[^>]*)?\/?>/i', (string)$body)) {
			$mailer->isHTML(true);
			$mailer->Body = $body;
			// Generate plain text alternative
			$mailer->AltBody = strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>'), "\n", $body));
		} else {
			$mailer->isHTML(false);
			$mailer->Body = $body;
		}

		// ---- ATTACHMENTS ----
		if (method_exists($mail, 'getAttachments')) {
			$attachments = $mail->getAttachments();
			if (is_array($attachments)) {
				foreach ($attachments as $attachment) {
					if (isset($attachment['path']) && file_exists($attachment['path'])) {
						$filename = isset($attachment['filename']) ? $attachment['filename'] : basename($attachment['path']);
						$contentType = isset($attachment['content-type']) ? $attachment['content-type'] : 'application/octet-stream';
						$mailer->addAttachment($attachment['path'], $filename, 'base64', $contentType);
					}
				}
			}
		}

		// ---- ADDITIONAL HEADERS ----
		if (method_exists($mail, 'getHeaders')) {
			$headers = $mail->getHeaders();
			if (is_array($headers)) {
				foreach ($headers as $header) {
					if (isset($header['name']) && isset($header['value'])) {
						$mailer->addCustomHeader($header['name'], $header['value']);
					}
				}
			}
		}
	}

	// =========================================================================
	// SETTINGS LOAD / SAVE (public for handler access)
	// =========================================================================

	/**
	 * Load all mail settings for a given context
	 *
	 * @param $contextId int
	 * @return array|null
	 */
	public function loadSettings($contextId) {
		$configSource = $this->getSetting($contextId, 'configSource');
		if (!$configSource) {
			return null;
		}

		return array(
			'configSource' => $configSource,
			'mailMethod' => $this->getSetting($contextId, 'mailMethod') ?: 'smtp',
			'smtpServer' => $this->getSetting($contextId, 'smtpServer') ?: '',
			'smtpPort' => $this->getSetting($contextId, 'smtpPort') ?: '587',
			'smtpEncryption' => $this->getSetting($contextId, 'smtpEncryption') ?: 'tls',
			'smtpUsername' => $this->getSetting($contextId, 'smtpUsername') ?: '',
			'smtpPassword' => $this->getSetting($contextId, 'smtpPassword') ?: '',
			'smtpAuthType' => $this->getSetting($contextId, 'smtpAuthType') ?: '',
			'envelopeSender' => $this->getSetting($contextId, 'envelopeSender') ?: '',
			'forceEnvelopeSender' => (bool)$this->getSetting($contextId, 'forceEnvelopeSender'),
			'dmarcCompliant' => (bool)$this->getSetting($contextId, 'dmarcCompliant'),
			'dmarcDisplayName' => $this->getSetting($contextId, 'dmarcDisplayName') ?: '%n via %s',
			'suppressCertCheck' => (bool)$this->getSetting($contextId, 'suppressCertCheck'),
		);
	}

	/**
	 * Save all mail settings for a given context
	 *
	 * @param $contextId int
	 * @param $settings array
	 */
	public function saveSettings($contextId, $settings) {
		$settingKeys = array(
			'configSource', 'mailMethod', 'smtpServer', 'smtpPort',
			'smtpEncryption', 'smtpUsername', 'smtpPassword', 'smtpAuthType',
			'envelopeSender', 'forceEnvelopeSender', 'dmarcCompliant',
			'dmarcDisplayName', 'suppressCertCheck', 'accessUserGroups',
		);

		foreach ($settingKeys as $key) {
			if (isset($settings[$key])) {
				$value = $settings[$key];
				if ($key === 'smtpPassword' && !empty($value)) {
					$value = $this->encryptPassword($value);
				}
				$this->updateSetting($contextId, $key, $value);
			}
		}
	}

	// =========================================================================
	// MAIL STATISTICS
	// =========================================================================

	/** @var string Prefix for the per-day counter settings */
	const MAIL_STATS_PREFIX = 'mailStatsDay_';

	/**
	 * Increment daily mail counter for a context.
	 *
	 * Uses an atomic SQL increment on a per-day plugin_settings row instead
	 * of a read-modify-write JSON blob, so concurrent sends never lose counts.
	 *
	 * @param $contextId int
	 */
	private function _incrementMailCounter($contextId) {
		try {
			$isNewDay = $this->_bumpDayCounter($contextId, self::MAIL_STATS_PREFIX . date('Y-m-d'), 1);

			// Prune counters older than 30 days once per day (on first mail of the day)
			if ($isNewDay) {
				Capsule::table('plugin_settings')
					->where('plugin_name', '=', $this->getName())
					->where('context_id', '=', (int)$contextId)
					->where('setting_name', 'like', self::MAIL_STATS_PREFIX . '%')
					->where('setting_name', '<', self::MAIL_STATS_PREFIX . date('Y-m-d', strtotime('-30 days')))
					->delete();
			}
		} catch (Exception $e) {
			// Don't let stats tracking break mail sending
			error_log('MailSettings Plugin stats error: ' . $e->getMessage());
		}
	}

	/**
	 * Atomically add $amount to a per-day counter row, creating it if needed.
	 *
	 * Note: these rows are written with raw SQL on purpose; they are only
	 * ever read back with raw SQL (getMailStats), so the PluginSettingsDAO
	 * file cache never needs to know about them.
	 *
	 * @param $contextId int
	 * @param $settingName string
	 * @param $amount int
	 * @return bool true if a new row was created (first increment of the day)
	 */
	private function _bumpDayCounter($contextId, $settingName, $amount) {
		$where = array(
			array('plugin_name', '=', $this->getName()),
			array('context_id', '=', (int)$contextId),
			array('setting_name', '=', $settingName),
		);

		$increment = $this->_counterIncrementSql((int)$amount);
		$affected = Capsule::table('plugin_settings')->where($where)
			->update(array('setting_value' => Capsule::raw($increment)));
		if ($affected) {
			return false;
		}

		try {
			Capsule::table('plugin_settings')->insert(array(
				'plugin_name' => $this->getName(),
				'context_id' => (int)$contextId,
				'setting_name' => $settingName,
				'setting_value' => (string)(int)$amount,
				'setting_type' => 'int',
			));
			return true;
		} catch (Exception $e) {
			// Unique-key race: another process inserted the row first — retry the increment
			Capsule::table('plugin_settings')->where($where)
				->update(array('setting_value' => Capsule::raw($increment)));
			return false;
		}
	}

	/**
	 * SQL expression adding $amount to the text column setting_value.
	 * MySQL/MariaDB convert text to a number implicitly; PostgreSQL needs
	 * explicit casts.
	 *
	 * @param $amount int
	 * @return string
	 */
	private function _counterIncrementSql($amount) {
		$amount = (int)$amount;
		if (Capsule::connection()->getDriverName() === 'pgsql') {
			return 'CAST(CAST(setting_value AS INTEGER) + ' . $amount . ' AS TEXT)';
		}
		return 'setting_value + ' . $amount;
	}

	/**
	 * Get mail statistics for a context
	 *
	 * @param $contextId int
	 * @return array with keys: today, week, month
	 */
	public function getMailStats($contextId) {
		$today = date('Y-m-d');
		$weekAgo = date('Y-m-d', strtotime('-7 days'));
		$monthAgo = date('Y-m-d', strtotime('-30 days'));

		$todayCount = 0;
		$weekCount = 0;
		$monthCount = 0;

		try {
			$this->_migrateLegacyMailStats($contextId);

			$rows = Capsule::table('plugin_settings')
				->where('plugin_name', '=', $this->getName())
				->where('context_id', '=', (int)$contextId)
				->where('setting_name', 'like', self::MAIL_STATS_PREFIX . '%')
				->get();

			foreach ($rows as $row) {
				$date = substr($row->setting_name, strlen(self::MAIL_STATS_PREFIX));
				$count = (int)$row->setting_value;
				if ($date < $monthAgo) {
					continue;
				}
				$monthCount += $count;
				if ($date >= $weekAgo) {
					$weekCount += $count;
				}
				if ($date === $today) {
					$todayCount = $count;
				}
			}
		} catch (Exception $e) {
			error_log('MailSettings Plugin stats read error: ' . $e->getMessage());
		}

		return array(
			'today' => $todayCount,
			'week' => $weekCount,
			'month' => $monthCount,
		);
	}

	/**
	 * One-time migration of the legacy "mailStats" JSON blob (<= v1.3.x)
	 * into per-day counter rows.
	 *
	 * @param $contextId int
	 */
	private function _migrateLegacyMailStats($contextId) {
		$legacy = $this->getSetting($contextId, 'mailStats');
		if (!$legacy) {
			return;
		}

		$stats = json_decode($legacy, true);
		if (is_array($stats)) {
			foreach ($stats as $date => $count) {
				if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date) || (int)$count <= 0) {
					continue;
				}
				$this->_bumpDayCounter($contextId, self::MAIL_STATS_PREFIX . $date, (int)$count);
			}
		}

		// Delete via the DAO so the plugin settings cache stays consistent
		$pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');
		$pluginSettingsDao->deleteSetting($contextId, $this->getName(), 'mailStats');
	}

	// =========================================================================
	// ACCESS CONTROL (public for handler access)
	// =========================================================================

	public function userHasAccess($user, $contextId) {
		if (!$user || !$contextId || $contextId === CONTEXT_SITE) {
			return false;
		}

		// Cache per request: this runs on every backend page via the
		// TemplateManager::display hook and involves several DB queries.
		$cacheKey = $user->getId() . ':' . $contextId;
		if (array_key_exists($cacheKey, $this->_accessCache)) {
			return $this->_accessCache[$cacheKey];
		}

		return $this->_accessCache[$cacheKey] = $this->_computeUserAccess($user, $contextId);
	}

	/**
	 * Uncached access computation. See userHasAccess().
	 *
	 * @param $user User
	 * @param $contextId int
	 * @return bool
	 */
	private function _computeUserAccess($user, $contextId) {
		$roleDao = DAORegistry::getDAO('RoleDAO');

		// Site Administrators can access any journal's settings
		if ($roleDao->userHasRole(CONTEXT_SITE, $user->getId(), ROLE_ID_SITE_ADMIN)) {
			return true;
		}

		$userGroupDao = DAORegistry::getDAO('UserGroupDAO');

		// Explicitly configured access groups take precedence. Only manager-role
		// groups of this context are honoured, so a stale or tampered setting
		// can never grant access beyond ROLE_ID_MANAGER.
		$configured = $this->getSetting($contextId, 'accessUserGroups');
		if (is_array($configured) && !empty($configured)) {
			$managerGroups = $this->getManagerGroups($contextId);
			foreach ($configured as $groupId) {
				$groupId = (int)$groupId;
				if (isset($managerGroups[$groupId]) && $userGroupDao->userInGroup($user->getId(), $groupId)) {
					return true;
				}
			}
			return false;
		}

		// Default heuristic: Journal Manager group only (NOT Journal Editor)
		$journalManagerGroupId = $this->detectJournalManagerGroupId($contextId);
		if ($journalManagerGroupId) {
			return (bool)$userGroupDao->userInGroup($user->getId(), $journalManagerGroupId);
		}

		return false;
	}

	/**
	 * Get all ROLE_ID_MANAGER user groups for a context.
	 *
	 * @param $contextId int
	 * @return array groupId => localized group name
	 */
	public function getManagerGroups($contextId) {
		$userGroupDao = DAORegistry::getDAO('UserGroupDAO');
		$groups = array();
		$result = $userGroupDao->getByRoleId($contextId, ROLE_ID_MANAGER);
		while ($group = $result->next()) {
			$groups[(int)$group->getId()] = (string)$group->getLocalizedName();
		}
		return $groups;
	}

	/**
	 * Identify the Journal Manager group for a context.
	 *
	 * In OJS 3.3 both "Journal manager" and "Journal editor" share
	 * ROLE_ID_MANAGER; we distinguish them by name/abbrev (EN and TR
	 * defaults), falling back to the first ROLE_ID_MANAGER group, which
	 * default OJS installations create before Journal Editor.
	 *
	 * @param $contextId int
	 * @return int|null
	 */
	public function detectJournalManagerGroupId($contextId) {
		$userGroupDao = DAORegistry::getDAO('UserGroupDAO');

		$managerGroups = $userGroupDao->getByRoleId($contextId, ROLE_ID_MANAGER);
		while ($group = $managerGroups->next()) {
			// (string) casts: getLocalizedAbbrev()/getLocalizedName() may return
			// null, which strtolower() rejects with a deprecation on PHP 8.1
			$abbrev = strtolower((string)$group->getLocalizedAbbrev());
			$name = strtolower((string)$group->getLocalizedName());

			if (strpos($name, 'manager') !== false || strpos($name, 'yönetici') !== false
				|| strpos($abbrev, 'jm') !== false) {
				return $group->getId();
			}
		}

		$managerGroups = $userGroupDao->getByRoleId($contextId, ROLE_ID_MANAGER);
		if ($firstGroup = $managerGroups->next()) {
			return $firstGroup->getId();
		}

		return null;
	}

	// =========================================================================
	// SECURITY / ENCRYPTION (public for handler access)
	// =========================================================================
	//
	// Stored formats (decryptPassword() reads all of them; encryptPassword()
	// writes only the current one, and older records are upgraded on use):
	//   - plain text               : very old installs
	//   - base64(iv.'::'.ct), "v2:": up to v1.4.2.0, legacy key
	//   - "v3:" iv:tag:ciphertext  : current — AES-256-GCM with a random key
	//                                file (see _getOrCreateFileSecretKey())

	/** @var string|null Per-request cache of the file-based secret key */
	private $_fileSecretKeyCache = null;

	public function encryptPassword($password) {
		$key = $this->_getOrCreateFileSecretKey();

		$iv = random_bytes(12); // 96-bit nonce, the standard size for GCM
		$tag = '';
		$ciphertext = openssl_encrypt($password, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
		if ($ciphertext === false) {
			error_log('MailSettings Plugin: password encryption failed (openssl_encrypt returned false).');
			throw new Exception('MailSettings Plugin: password encryption failed.');
		}

		return 'v3:' . base64_encode($iv) . ':' . base64_encode($tag) . ':' . base64_encode($ciphertext);
	}

	/**
	 * Decrypt a stored password. Pure function: never writes anything, never
	 * generates a new key. Use getDecryptedPassword() from mail-sending code
	 * paths instead — it additionally migrates older formats forward.
	 *
	 * @param $encryptedPassword string
	 * @return string|null Plaintext password, '' if nothing was stored, or
	 *         null if the stored value exists but could not be decrypted
	 *         (this must never be treated as if it were the real password).
	 */
	public function decryptPassword($encryptedPassword) {
		if (empty($encryptedPassword)) {
			return '';
		}

		// Current format: v3:<base64 iv>:<base64 tag>:<base64 ciphertext>
		if (strncmp($encryptedPassword, 'v3:', 3) === 0) {
			$parts = explode(':', $encryptedPassword, 4);
			if (count($parts) === 4) {
				$iv = base64_decode($parts[1], true);
				$tag = base64_decode($parts[2], true);
				$ciphertext = base64_decode($parts[3], true);
				$key = $this->_readFileSecretKeyOrNull();
				if ($key !== null && $iv !== false && $tag !== false && $ciphertext !== false) {
					$decrypted = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
					if ($decrypted !== false) {
						return $decrypted;
					}
				}
				if ($key === null) {
					error_log('MailSettings Plugin: secret key file is missing or unreadable — cannot decrypt the stored SMTP password. Re-enter it in the plugin settings.');
				} else {
					error_log('MailSettings Plugin: password decryption failed (v3, authentication tag mismatch). Re-enter the SMTP password in the plugin settings.');
				}
			} else {
				error_log('MailSettings Plugin: malformed v3 password record.');
			}
			return null;
		}

		// v2 (v1.4.0–v1.4.2): "v2:" + base64(iv) + ":" + ciphertext, legacy key
		if (strncmp($encryptedPassword, 'v2:', 3) === 0) {
			$parts = explode(':', $encryptedPassword, 3);
			if (count($parts) === 3) {
				$iv = base64_decode($parts[1], true);
				if ($iv !== false) {
					$decrypted = openssl_decrypt($parts[2], 'aes-256-cbc', $this->_getLegacyDbDerivedKey(), 0, $iv);
					if ($decrypted !== false) {
						return $decrypted;
					}
				}
			}
			error_log('MailSettings Plugin: legacy (v2) password decryption failed. Re-enter the SMTP password in the plugin settings.');
			return null;
		}

		// Original legacy format (<= v1.3.x): base64(rawIV . '::' . ciphertext), legacy key
		$data = base64_decode($encryptedPassword);
		if ($data === false || strpos($data, '::') === false) {
			// Plain-text password stored by very old versions — use as-is
			return $encryptedPassword;
		}

		$parts = explode('::', $data, 2);
		$decrypted = openssl_decrypt($parts[1], 'aes-256-cbc', $this->_getLegacyDbDerivedKey(), 0, $parts[0]);
		if ($decrypted !== false) {
			return $decrypted;
		}

		error_log('MailSettings Plugin: legacy password decryption failed. Re-enter the SMTP password in the plugin settings.');
		return null;
	}

	/**
	 * Decrypt a stored password for actual use (sending mail), opportunistically
	 * upgrading it to the current storage format when it isn't already.
	 *
	 * The upgrade is a plain re-save (no journal-specific state changes), so a
	 * failure to migrate is logged and otherwise ignored — the caller still
	 * gets a working plaintext password for this send, and migration is
	 * retried on the next one.
	 *
	 * @param $contextId int
	 * @param $encryptedPassword string
	 * @return string|null Plaintext, '' if nothing was stored, or null on failure.
	 */
	public function getDecryptedPassword($contextId, $encryptedPassword) {
		$plaintext = $this->decryptPassword($encryptedPassword);
		if ($plaintext === null || $plaintext === '') {
			return $plaintext;
		}

		if (strncmp($encryptedPassword, 'v3:', 3) !== 0) {
			try {
				$this->updateSetting($contextId, 'smtpPassword', $this->encryptPassword($plaintext));
			} catch (Exception $e) {
				error_log('MailSettings Plugin: could not migrate the stored password to the current format: ' . $e->getMessage());
			}
		}

		return $plaintext;
	}

	/**
	 * Check whether the stored SMTP password can currently be decrypted, for
	 * showing a warning on the settings page. Read-only — never migrates or
	 * writes anything (unlike getDecryptedPassword()), so it's safe to call
	 * on every page view.
	 *
	 * @param $contextId int
	 * @return bool
	 */
	public function passwordNeedsReentry($contextId) {
		$encrypted = $this->getSetting($contextId, 'smtpPassword');
		if (empty($encrypted)) {
			return false;
		}
		return $this->decryptPassword($encrypted) === null;
	}

	/**
	 * Read the file-based secret key, generating and persisting a new one if
	 * none exists yet. Used only when writing a new encrypted password —
	 * never call this from a decrypt path (see _readFileSecretKeyOrNull()).
	 *
	 * @return string Raw 32-byte key
	 * @throws Exception if the key directory/file cannot be created or read
	 */
	private function _getOrCreateFileSecretKey() {
		$key = $this->_readFileSecretKeyOrNull();
		if ($key !== null) {
			return $key;
		}

		$path = $this->_getSecretKeyPath();
		if ($path === null) {
			throw new Exception('MailSettings Plugin: could not determine a secret key path ([files] files_dir is not configured).');
		}

		if (file_exists($path)) {
			// Existed but _readFileSecretKeyOrNull() rejected it (wrong size /
			// unreadable) — don't silently overwrite a file that may still be
			// needed to decrypt older records; surface a clear error instead.
			throw new Exception('MailSettings Plugin: secret key file exists but is invalid or unreadable: ' . $path . '. Fix its permissions/content, or remove it to generate a new one (any passwords already encrypted with the old key will need to be re-entered).');
		}

		$dir = dirname($path);
		if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
			throw new Exception('MailSettings Plugin: could not create the secret key directory: ' . $dir . '. Check that the web server can write to the OJS files directory.');
		}

		$newKey = random_bytes(32);
		if (@file_put_contents($path, $newKey, LOCK_EX) !== 32) {
			throw new Exception('MailSettings Plugin: could not write the secret key file: ' . $path . '. Check that the web server can write to the OJS files directory.');
		}
		@chmod($path, 0600);

		$this->_fileSecretKeyCache = $newKey;
		return $newKey;
	}

	/**
	 * Read the file-based secret key without ever creating one.
	 *
	 * @return string|null Raw 32-byte key, or null if it doesn't exist / isn't
	 *         readable / isn't the expected size.
	 */
	private function _readFileSecretKeyOrNull() {
		if ($this->_fileSecretKeyCache !== null) {
			return $this->_fileSecretKeyCache;
		}

		$path = $this->_getSecretKeyPath();
		if ($path === null || !is_file($path) || !is_readable($path)) {
			return null;
		}

		$key = @file_get_contents($path);
		if ($key === false || strlen($key) !== 32) {
			return null;
		}

		return $this->_fileSecretKeyCache = $key;
	}

	/**
	 * @return string|null Absolute path to the secret key file, or null if
	 *         the OJS files directory isn't configured.
	 */
	private function _getSecretKeyPath() {
		$filesDir = Config::getVar('files', 'files_dir');
		if (!$filesDir) {
			return null;
		}
		return rtrim($filesDir, '/\\') . DIRECTORY_SEPARATOR . 'mailSettings' . DIRECTORY_SEPARATOR . 'secret.key';
	}

	/**
	 * Legacy key used by formats up to v1.4.2.0. Only for reading older
	 * records; never used for new encryption.
	 *
	 * @return string
	 */
	private function _getLegacyDbDerivedKey() {
		$dbPassword = Config::getVar('database', 'password');
		$salt = Config::getVar('general', 'installed') ? 'mailSettings_v1' : 'ms_fallback';
		return hash('sha256', $dbPassword . $salt, true);
	}

	// =========================================================================
	// TEST MAIL (public for handler access)
	// =========================================================================

	public function sendTestEmail($testEmail, $contextId) {
		$steps = array();
		$settings = $this->_getEffectiveSettings($contextId);

		if (!$settings) {
			$steps[] = array('status' => 'info', 'message' => __('plugins.generic.mailSettings.test.usingDefault'));
		}

		// Find PHPMailer class
		$phpMailerClass = $this->_loadPhpMailerClass();

		if (!$phpMailerClass) {
			return array(
				'success' => false,
				'steps' => array(array('status' => 'error', 'message' => __('plugins.generic.mailSettings.test.phpmailerNotFound'))),
			);
		}

		try {
			$mailer = new $phpMailerClass(true);

			if ($settings && $settings['configSource'] === 'custom') {
				// Use shared transport configuration
				$this->_configureMailerTransport($mailer, $settings, $contextId);

				$mailMethod = isset($settings['mailMethod']) ? $settings['mailMethod'] : 'smtp';
				if ($mailMethod === 'smtp') {
					$steps[] = array(
						'status' => 'info',
						'message' => __('plugins.generic.mailSettings.test.connecting',
							array('server' => $settings['smtpServer'], 'port' => $settings['smtpPort']))
					);
				} elseif ($mailMethod === 'phpmail') {
					$steps[] = array('status' => 'info', 'message' => __('plugins.generic.mailSettings.test.usingPhpMail'));
				} elseif ($mailMethod === 'sendmail') {
					$steps[] = array('status' => 'info', 'message' => __('plugins.generic.mailSettings.test.usingSendmail'));
				}
			} else {
				$smtp = Config::getVar('email', 'smtp');
				if ($smtp) {
					$mailer->isSMTP();
					$mailer->Host = Config::getVar('email', 'smtp_server');
					$mailer->Port = Config::getVar('email', 'smtp_port', 25);
					$smtpAuth = Config::getVar('email', 'smtp_auth');
					if ($smtpAuth) {
						$mailer->SMTPAuth = true;
						$mailer->SMTPSecure = $smtpAuth;
						$mailer->Username = Config::getVar('email', 'smtp_username');
						$mailer->Password = Config::getVar('email', 'smtp_password');
					}
					$steps[] = array(
						'status' => 'info',
						'message' => __('plugins.generic.mailSettings.test.connecting',
							array('server' => $mailer->Host, 'port' => $mailer->Port))
					);
				} else {
					$mailer->isMail();
					$steps[] = array('status' => 'info', 'message' => __('plugins.generic.mailSettings.test.usingPhpMail'));
				}
			}

			// Interactive test: fail within 30s on an unreachable server instead
			// of PHPMailer's 300s default, so the settings page gets a real
			// error back well before its own 60s request timeout.
			$mailer->Timeout = 30;

			$siteName = $this->_getJournalDisplayName($contextId);
			$fromEmail = ($settings && !empty($settings['envelopeSender']))
				? $settings['envelopeSender']
				: (($settings && !empty($settings['smtpUsername']))
					? $settings['smtpUsername']
					// tara-yoksay: H09 OJS core's own default sender, used only when config.inc.php sets none
					: Config::getVar('email', 'default_envelope_sender', 'pkp@pkp.sfu.ca'));

			$mailer->setFrom($fromEmail, $siteName . ' - Mail Test');
			$mailer->addAddress($testEmail);
			$mailer->isHTML(true);
			$mailer->CharSet = Config::getVar('i18n', 'client_charset', 'utf-8');
			$mailer->Subject = __('plugins.generic.mailSettings.test.subject', array('siteName' => $siteName));
			$mailer->Body = $this->_getTestEmailBody($siteName, $settings);
			$mailer->AltBody = __('plugins.generic.mailSettings.test.bodyPlain', array('siteName' => $siteName));

			$steps[] = array('status' => 'info', 'message' => __('plugins.generic.mailSettings.test.authenticating'));

			$mailer->send();

			$steps[] = array('status' => 'success', 'message' => __('plugins.generic.mailSettings.test.authSuccess'));
			$steps[] = array('status' => 'success', 'message' => __('plugins.generic.mailSettings.test.sendSuccess', array('email' => $testEmail)));

			return array(
				'success' => true,
				'steps' => $steps,
				'message' => __('plugins.generic.mailSettings.test.allPassed'),
			);

		} catch (\Throwable $e) {
			$steps[] = array('status' => 'error', 'message' => $e->getMessage());
			// A decrypt failure already produces a complete, specific message —
			// the generic "check your username/password" suggestion would be
			// redundant and slightly misleading (the credentials are fine; the
			// stored copy just can't be read back).
			if (!($e instanceof MailSettingsDecryptException)) {
				$suggestion = $this->_getErrorSuggestion($e->getMessage(), $settings);
				if ($suggestion) {
					$steps[] = array('status' => 'info', 'message' => $suggestion);
				}
			}
			return array(
				'success' => false,
				'steps' => $steps,
				'message' => __('plugins.generic.mailSettings.test.failed'),
			);
		}
	}

	/**
	 * Human-readable name for mail subjects/sender names: the journal name,
	 * then the site title, then "OJS". The journal is loaded by ID rather than
	 * from the request so this also works from the command line, where there
	 * is no request context.
	 *
	 * @param $contextId int
	 * @return string Never empty
	 */
	private function _getJournalDisplayName($contextId) {
		$name = '';

		if ($contextId && $contextId !== CONTEXT_SITE) {
			try {
				$context = Application::getContextDAO()->getById($contextId);
				if ($context) {
					$name = trim((string)$context->getLocalizedName());
				}
			} catch (Exception $e) {
				error_log('MailSettings Plugin: could not load journal ' . (int)$contextId . ' for its name: ' . $e->getMessage());
			}
		}

		if ($name === '' && Config::getVar('general', 'installed')) {
			$site = Application::get()->getRequest()->getSite();
			if ($site) {
				$name = trim((string)$site->getLocalizedTitle());
			}
		}

		return $name !== '' ? $name : 'OJS';
	}

	private function _getTestEmailBody($siteName, $settings) {
		$method = ($settings) ? ($settings['mailMethod'] ?? 'smtp') : 'config default';
		$server = ($settings && isset($settings['smtpServer'])) ? $settings['smtpServer'] : 'config.inc.php';

		$html = '<div style="font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px;">';
		$html .= '<div style="background: #004165; color: white; padding: 20px; border-radius: 4px 4px 0 0;">';
		$html .= '<h2 style="margin:0;">&#10004; ' . __('plugins.generic.mailSettings.test.emailTitle') . '</h2>';
		$html .= '</div>';
		$html .= '<div style="border: 1px solid #ddd; border-top: none; padding: 20px; border-radius: 0 0 4px 4px;">';
		$html .= '<p>' . __('plugins.generic.mailSettings.test.emailBody', array('siteName' => htmlspecialchars($siteName))) . '</p>';
		$html .= '<table style="width:100%; border-collapse:collapse; margin-top:15px;">';
		$html .= '<tr><td style="padding:8px; border-bottom:1px solid #eee; font-weight:bold;">' . __('plugins.generic.mailSettings.test.method') . '</td><td style="padding:8px; border-bottom:1px solid #eee;">' . htmlspecialchars(strtoupper($method)) . '</td></tr>';
		$html .= '<tr><td style="padding:8px; border-bottom:1px solid #eee; font-weight:bold;">' . __('plugins.generic.mailSettings.test.server') . '</td><td style="padding:8px; border-bottom:1px solid #eee;">' . htmlspecialchars($server) . '</td></tr>';
		$html .= '<tr><td style="padding:8px; font-weight:bold;">' . __('plugins.generic.mailSettings.test.time') . '</td><td style="padding:8px;">' . gmdate('Y-m-d H:i:s') . ' (UTC)</td></tr>';
		$html .= '</table>';
		$html .= '<p style="margin-top:20px; color: #666; font-size: 12px;">' . __('plugins.generic.mailSettings.test.footer') . '</p>';
		$html .= '</div></div>';

		return $html;
	}

	private function _getErrorSuggestion($errorMessage, $settings) {
		$errorLower = strtolower($errorMessage);

		if (strpos($errorLower, 'authentication') !== false || strpos($errorLower, 'password') !== false) {
			if ($settings && strpos($settings['smtpServer'] ?? '', 'gmail') !== false) {
				return __('plugins.generic.mailSettings.test.suggestion.gmail');
			}
			if ($settings && strpos($settings['smtpServer'] ?? '', 'office365') !== false) {
				return __('plugins.generic.mailSettings.test.suggestion.office365');
			}
			return __('plugins.generic.mailSettings.test.suggestion.auth');
		}

		if (strpos($errorLower, 'connect') !== false || strpos($errorLower, 'timeout') !== false) {
			return __('plugins.generic.mailSettings.test.suggestion.connection');
		}

		if (strpos($errorLower, 'certificate') !== false || strpos($errorLower, 'ssl') !== false) {
			return __('plugins.generic.mailSettings.test.suggestion.ssl');
		}

		return null;
	}

	// =========================================================================
	// PRESETS
	// =========================================================================

	public static function getPresets() {
		return array(
			'gmail' => array(
				'name' => 'Gmail / Google Workspace',
				'server' => 'smtp.gmail.com',
				'port' => '587',
				'encryption' => 'tls',
				'authType' => '',
				'note' => 'plugins.generic.mailSettings.preset.gmail.note',
			),
			'office365' => array(
				'name' => 'Office 365 / Outlook',
				'server' => 'smtp.office365.com',
				'port' => '587',
				'encryption' => 'tls',
				'authType' => '',
				'note' => 'plugins.generic.mailSettings.preset.office365.note',
			),
			'yandex' => array(
				'name' => 'Yandex Mail',
				'server' => 'smtp.yandex.com',
				'port' => '465',
				'encryption' => 'ssl',
				'authType' => '',
				'note' => '',
			),
			'zoho' => array(
				'name' => 'Zoho Mail',
				'server' => 'smtp.zoho.com',
				'port' => '465',
				'encryption' => 'ssl',
				'authType' => '',
				'note' => '',
			),
			'custom' => array(
				'name' => 'Custom SMTP',
				'server' => '',
				'port' => '587',
				'encryption' => 'tls',
				'authType' => '',
				'note' => '',
			),
		);
	}
}

/**
 * Thrown when a stored SMTP password exists but cannot be decrypted.
 * Callers use this to skip the generic "check your username and password"
 * suggestion, since it doesn't apply here.
 */
class MailSettingsDecryptException extends Exception {
}
