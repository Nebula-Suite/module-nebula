<?php

declare(strict_types=1);

namespace Nebula\Core\ViewModel;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The branding panel beside the sign-in form: logo, title, subtitle, tagline.
 *
 * These were hard-coded in `login_branding.phtml`, and not only unconfigurable
 * — they were the only strings on the login screen not wrapped in `__()`, so
 * "Administration Panel" stayed English on every locale while the form beside
 * it translated.
 *
 * Both problems have the same shape and one answer: an empty setting falls back
 * to a `__()` default, and a filled one is shown verbatim. So an install that
 * configures nothing gets translated Nebula wording, an install that types its
 * own gets exactly what it typed, and nobody has to choose between the two.
 * (Verbatim is the only honest treatment of admin-entered text: it is typed in
 * one language, and running it through the translator would look up a phrase
 * that no CSV can contain.)
 *
 * Default scope only. There is one admin login screen, so the config group
 * declares no website or store-view scope and this reads none.
 */
class LoginBranding implements ArgumentInterface
{
    public const XML_PATH_LOGO = 'nebula/login/logo';
    public const XML_PATH_TITLE = 'nebula/login/title';
    public const XML_PATH_SUBTITLE = 'nebula/login/subtitle';
    public const XML_PATH_TAGLINE = 'nebula/login/tagline';

    /**
     * Where `Backend\Image\Logo` puts the upload, matching the `base_url`
     * declared on the field in system.xml.
     */
    private const MEDIA_SUBPATH = 'nebula/login/';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function getTitle(): string
    {
        return $this->configuredOr(self::XML_PATH_TITLE, (string) __('Nebula'));
    }

    public function getSubtitle(): string
    {
        return $this->configuredOr(self::XML_PATH_SUBTITLE, (string) __('Administration Panel'));
    }

    public function getTagline(): string
    {
        return $this->configuredOr(
            self::XML_PATH_TAGLINE,
            (string) __('Modern eCommerce management — built for speed, clarity and control.')
        );
    }

    /**
     * The uploaded logo's URL, or an empty string when none is set.
     *
     * Empty rather than a packaged fallback on purpose: the Nebula mark lives
     * in the *theme* (`src/theme-adminhtml-nebula/web/images/`), not in
     * this module, so resolving it belongs to the template's `getViewFileUrl()`
     * — which asks the current theme and therefore keeps working for anyone who
     * inherits the theme and drops in their own file.
     *
     * A stored filename that no longer exists on disk still produces a URL
     * here, and that is deliberate: the alternative is a filesystem check on
     * every render of a page that is otherwise free, and a broken image is a
     * visible, self-explaining problem on the one screen an admin sees before
     * they can fix anything.
     */
    public function getLogoUrl(): string
    {
        $uploaded = $this->configured(self::XML_PATH_LOGO);

        if ($uploaded === '') {
            return '';
        }

        try {
            $mediaBase = $this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);

            return $mediaBase . self::MEDIA_SUBPATH . ltrim($uploaded, '/');
        } catch (\Throwable) {
            // No store context (a very early failure, or a CLI render). The
            // template's own fallback is always resolvable.
            return '';
        }
    }

    /**
     * The logo's alt text. The title, because on this screen the logo and the
     * title say the same thing — repeating it to a screen reader is noise, but
     * an empty alt on the only image on the page is worse.
     */
    public function getLogoAlt(): string
    {
        return $this->getTitle();
    }

    private function configuredOr(string $path, string $default): string
    {
        $value = $this->configured($path);

        return $value !== '' ? $value : $default;
    }

    private function configured(string $path): string
    {
        return trim((string) $this->scopeConfig->getValue($path));
    }
}
