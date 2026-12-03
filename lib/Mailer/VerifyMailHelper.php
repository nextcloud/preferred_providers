<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2018 John Molakvoæ (skjnldsv) <skjnldsv@protonmail.com>
 * SPDX-FileCopyrightText: 2017 Lukas Reschke <lukas@statuscode.ch>
 * SPDX-FileCopyrightText: 2024 Seyed Masih Sajadi <smasihsajadi@gmail.com>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Preferred_Providers\Mailer;

use OCA\Theming\ThemingDefaults;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;

class VerifyMailHelper {

	/** @var string */
	protected $appName;
	/** @var ThemingDefaults */
	private $themingDefaults;
	/** @var IURLGenerator */
	private $urlGenerator;
	/** @var IL10N */
	private $l10n;
	/** @var IMailer */
	private $mailer;
	/** @var ISecureRandom */
	private $secureRandom;
	/** @var ITimeFactory */
	private $timeFactory;
	/** @var IConfig */
	private $config;
	/** @var ICrypto */
	private $crypto;

	/**
	 * @param string $appName
	 * @param ThemingDefaults $themingDefaults
	 * @param IURLGenerator $urlGenerator
	 * @param IL10N $l10n
	 * @param IMailer $mailer
	 * @param ISecureRandom $secureRandom
	 * @param ITimeFactory $timeFactory
	 * @param IConfig $config
	 * @param ICrypto $crypto
	 */
	public function __construct(string $appName,
		ThemingDefaults $themingDefaults,
		IURLGenerator $urlGenerator,
		IL10N $l10n,
		IMailer $mailer,
		ISecureRandom $secureRandom,
		ITimeFactory $timeFactory,
		IConfig $config,
		ICrypto $crypto) {
		$this->appName = $appName;
		$this->themingDefaults = $themingDefaults;
		$this->urlGenerator = $urlGenerator;
		$this->l10n = $l10n;
		$this->mailer = $mailer;
		$this->secureRandom = $secureRandom;
		$this->timeFactory = $timeFactory;
		$this->config = $config;
		$this->crypto = $crypto;
	}

	/**
	 * Set the IL10N object
	 *
	 * @param IL10N $l10n
	 */
	public function setL10N(IL10N $l10n): void {
		$this->l10n = $l10n;
	}

	/**
	 * Generate token and mail template
	 *
	 * @param IUser $user
	 * @param bool $verified is the mail verified
	 * @return IEMailTemplate
	 */
	public function generateTemplate(IUser $user, bool $verified = false, bool $expired = false): IEMailTemplate {
		// set base data
		$userId = $user->getUID();

		// generate token + link
		$token = $this->generateVerifyToken($user);
		$link = $verified ? $this->urlGenerator->getAbsoluteURL('/')
			: $this->urlGenerator->linkToRouteAbsolute($this->appName . '.mail.confirmmailaddress', ['email' => $userId, 'token' => $token]);

		// generate mail template
		$emailTemplate = $this->mailer->createEMailTemplate('account.Welcome', [
			'link' => $link,
			'email' => $userId,
			'instancename' => $this->themingDefaults->getName()
		]);

		if ($verified) {
			$emailTemplate = $this->generateVerifiedMailBody($emailTemplate, $userId, $link);
		} elseif ($expired) {
			$emailTemplate = $this->generateFailedVerifyMailBody($emailTemplate, $userId);
		} else {
			$emailTemplate = $this->generateNonVerifiedMailBody($emailTemplate, $userId, $link);
		}

		return $emailTemplate;
	}

	/**
	 * Generate mail body for the welcome mail
	 */
	protected function generateVerifiedMailBody(IEMailTemplate $emailTemplate, string $userId, string $link): IEMailTemplate {
		$emailTemplate->setSubject($this->l10n->t('Welcome to your %s account', [$this->themingDefaults->getName()]));
		$emailTemplate->addHeader();
		$emailTemplate->addBodyText($this->l10n->t('Your %1$s account %2$s is now verified!', [$this->themingDefaults->getName(), $userId]));
		$leftButtonText = $this->l10n->t('Start using %s', [$this->themingDefaults->getName()]);
		$emailTemplate->addBodyButtonGroup(
			$leftButtonText,
			$link,
			$this->l10n->t('Install mobile or desktop client'),
			'https://nextcloud.com/install/#install-clients'
		);
		$emailTemplate->addFooter();
		return $emailTemplate;
	}

	/**
	 * Generate mail body for the verification mail
	 */
	protected function generateNonVerifiedMailBody(IEMailTemplate $emailTemplate, string $userId, string $link): IEMailTemplate {
		$emailTemplate->setSubject($this->l10n->t('Verify your %s account', [$this->themingDefaults->getName()]));
		$emailTemplate->addHeader();
		$emailTemplate->addBodyText($this->l10n->t('Just one step left to complete your account setup.'));
		$buttonText = $this->l10n->t('Click here to verify your email address');
		$emailTemplate->addBodyButton(
			$buttonText,
			$link
		);
		$emailTemplate->addFooter();
		return $emailTemplate;
	}

	/**
	 * Generate mail body for the disable warning mail
	 */
	protected function generateFailedVerifyMailBody(IEMailTemplate $emailTemplate, string $userId): IEMailTemplate {
		$emailTemplate->setSubject($this->l10n->t('Your %s account has been disabled', [$this->themingDefaults->getName()]));
		$emailTemplate->addHeader();
		$emailTemplate->addBodyText($this->l10n->t('Your %1$s account %2$s has been disabled because it was not verified in time.', [$this->themingDefaults->getName(), $userId]));
		$reactivateLink = $this->urlGenerator->linkToRouteAbsolute($this->appName . '.reactivate.showform');
		$emailTemplate->addBodyButton(
			$this->l10n->t('Reactivate your account'),
			$reactivateLink
		);
		$emailTemplate->addFooter();
		return $emailTemplate;
	}

	/**
	 * Sends a welcome mail to $user to ask him to verify his mail address
	 *
	 * @param IUser $user
	 * @param IEmailTemplate $emailTemplate
	 *
	 * @throws \Exception If mail could not be sent
	 */
	public function sendMail(IUser $user,
		IEMailTemplate $emailTemplate): void {
		$message = $this->mailer->createMessage();
		$message->setTo([$user->getEMailAddress() => $user->getDisplayName()]);
		$message->useTemplate($emailTemplate);
		$this->mailer->send($message);
	}

	/**
	 * Generate and save the verify mail token
	 *
	 * @param IUser $user
	 * @return string the token
	 */
	private function generateVerifyToken(IUser $user): string {
		$token = $this->secureRandom->generate(
			21,
			ISecureRandom::CHAR_DIGITS
			. ISecureRandom::CHAR_LOWER
			. ISecureRandom::CHAR_UPPER
		);
		$tokenValue = $this->timeFactory->getTime() . ':' . $token;
		$mailAddress = $user->getEMailAddress() ?? '';
		$encryptedValue = $this->crypto->encrypt($tokenValue, $mailAddress . $this->config->getSystemValue('secret'));
		$this->config->setUserValue($user->getUID(), $this->appName, 'verify_token', $encryptedValue);
		return $token;
	}
}
