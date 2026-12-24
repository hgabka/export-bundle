<?php

namespace Hgabka\ExportBundle\Controller;

use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Publish\Publisher;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A protected published file, for whoever has its link. There is no login: the token in the address is the key.
 */
#[AsController]
final readonly class FeedController
{
    public function __construct(
        private ExportRegistry $registry,
        private Publisher $publisher,
    ) {
    }

    /**
     * A wrong token, an unknown, switched off or not yet made file look the same: not found.
     *
     * @throws NotFoundHttpException
     * @throws ExportException
     * @throws InvalidArgumentException
     * @throws FileException
     * @throws LogicException
     * @throws \Random\RandomException
     */
    public function __invoke(Request $request, string $token, string $file): BinaryFileResponse
    {
        foreach ($this->registry->published() as $code => $definition) {
            if (!$definition->protected || $definition->publish !== $file) {
                continue;
            }
            if (!$this->publisher->isTokenValid($code, $token) || !$this->publisher->isActive($code) || !is_file($path = $this->publisher->path($code))) {
                break;
            }

            $response = new BinaryFileResponse($path, 200, ['Content-Type' => $definition->formats[0]->mimeType()], false);
            $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $file, (string) preg_replace('/[^\x20-\x7e]|%/', '_', $file));
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            // the partner may ask "has it changed", but no shared cache keeps it
            $response->headers->addCacheControlDirective('private');
            $response->headers->addCacheControlDirective('no-cache');
            $response->isNotModified($request);

            return $response;
        }

        throw new NotFoundHttpException();
    }
}
