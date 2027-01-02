<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Backend\App\AbstractAction;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\ForwardFactory;
use Magento\Framework\Controller\ResultInterface;
use Nebula\Core\Api\V1\AdminThemeStateInterface;

/**
 * Answers Braintree's virtual terminal with the admin's 404 page.
 *
 * The screen takes a card through RequireJS and jQuery, which Nebula does not load, so its Take
 * Payment button can never do anything. Its menu entry already goes with the Operations container
 * that Nebula_Menu removes. Under a legacy admin theme the screen works and stays.
 *
 * On `dispatch()` because Braintree's `execute()` declares a page or redirect as its return type.
 */
class RemoveBraintreeVirtualTerminal
{
    /**
     * @param AdminThemeStateInterface $themeState
     * @param ForwardFactory $forwardFactory
     */
    public function __construct(
        private readonly AdminThemeStateInterface $themeState,
        private readonly ForwardFactory $forwardFactory
    ) {
    }

    /**
     * @param AbstractAction $subject
     * @param callable $proceed
     * @param RequestInterface $request
     * @return ResponseInterface|ResultInterface
     */
    public function aroundDispatch(AbstractAction $subject, callable $proceed, RequestInterface $request)
    {
        if (!$this->themeState->isNebulaRendering()) {
            return $proceed($request);
        }

        return $this->forwardFactory->create()->forward('noroute');
    }
}
