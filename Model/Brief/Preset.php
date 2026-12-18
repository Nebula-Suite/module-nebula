<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

/**
 * One role preset of the Morning Brief: which blocks it hides and where it puts the
 * ones it names. A block the preset does not name keeps its own sort order and shows,
 * so a third party block appears in every preset unless a preset hides it.
 */
class Preset
{
    /**
     * @param string $id
     * @param string $label translated when declared translatable in di.xml
     * @param array<string, int> $positions block id to position, on the providers' sort order scale
     * @param string[] $hidden block ids left out
     */
    public function __construct(
        private readonly string $id,
        private readonly string $label,
        private readonly array $positions = [],
        private readonly array $hidden = []
    ) {
    }

    /**
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @return string
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @param string $blockId
     * @return bool
     */
    public function shows(string $blockId): bool
    {
        return !in_array($blockId, $this->hidden, true);
    }

    /**
     * @param string $blockId
     * @param int $default the block's own sort order
     * @return int
     */
    public function position(string $blockId, int $default): int
    {
        return $this->positions[$blockId] ?? $default;
    }
}
