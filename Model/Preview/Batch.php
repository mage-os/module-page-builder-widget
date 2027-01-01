<?php
declare(strict_types=1);

namespace MageOS\PageBuilderWidget\Model\Preview;

/**
 * The preview batch of the current storefront request (set by the render controller, read by the block that renders
 * it).
 */
class Batch
{
    /** @var array<string, string> */
    private array $directives = [];

    /** @var string */
    private string $marker = '';

    /**
     * Sets the directives to render and the marker that separates them
     *
     * @param array<string,string> $directives widget directives by preview id
     * @param string $marker
     */
    public function set(array $directives, string $marker): void
    {
        $this->directives = $directives;
        $this->marker = $marker;
    }

    /**
     * The directives to render
     *
     * @return array<string, string>
     */
    public function getDirectives(): array
    {
        return $this->directives;
    }

    /**
     * The marker that separates the previews
     */
    public function getMarker(): string
    {
        return $this->marker;
    }
}
