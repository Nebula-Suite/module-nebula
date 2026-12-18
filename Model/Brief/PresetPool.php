<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Backend\Model\Auth\Session as AuthSession;

/**
 * The Morning Brief role presets and the one each admin reads. An admin's own choice is
 * kept in their user extra data; without one, the preset that fits their ACL best wins:
 * the largest share of its blocks they may see, then the most blocks, then declared order.
 * A full admin can see every block, so the first declared preset is theirs.
 */
class PresetPool
{
    public const EXTRA_KEY = 'nebulaBriefPreset';

    /** @var array<string, Preset>|null */
    private ?array $built = null;

    /**
     * @param AuthSession $authSession
     * @param array<string, array{label?: string, positions?: array<string, int|string>, hidden?: array<string, string>}> $presets
     *        keyed by preset id, in declared order
     */
    public function __construct(
        private readonly AuthSession $authSession,
        private readonly array $presets = []
    ) {
    }

    /**
     * Presets that would show this admin at least one block, in declared order.
     *
     * @param string[] $allowed block ids the admin may see
     * @return array<string, Preset>
     */
    public function getOptions(array $allowed): array
    {
        return array_filter(
            $this->build(),
            static fn (Preset $preset): bool => array_filter($allowed, $preset->shows(...)) !== []
        );
    }

    /**
     * @param string[] $known every registered block id
     * @param string[] $allowed block ids the admin may see
     * @param string|null $requested preset id from the request
     * @param bool $remember store a valid requested preset as the admin's choice
     * @return Preset
     */
    public function resolve(array $known, array $allowed, ?string $requested = null, bool $remember = false): Preset
    {
        $options = $this->getOptions($allowed);
        if ($options === []) {
            return new Preset('all', 'All blocks');
        }
        $stored = $this->storedId();
        if ($requested !== null && isset($options[$requested])) {
            if ($remember && $requested !== $stored) {
                $this->store($requested);
            }

            return $options[$requested];
        }
        if ($stored !== null && isset($options[$stored])) {
            return $options[$stored];
        }

        return $this->bestFit($options, $known, $allowed);
    }

    /**
     * @param array<string, Preset> $options
     * @param string[] $known
     * @param string[] $allowed
     * @return Preset
     */
    private function bestFit(array $options, array $known, array $allowed): Preset
    {
        $best = null;
        $bestScore = [-1.0, -1];
        foreach ($options as $preset) {
            $shown = array_filter($known, $preset->shows(...));
            $seen = count(array_intersect($shown, $allowed));
            $score = [$seen / max(1, count($shown)), $seen];
            if ($score > $bestScore) {
                $best = $preset;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @return array<string, Preset>
     */
    private function build(): array
    {
        if ($this->built !== null) {
            return $this->built;
        }
        $this->built = [];
        foreach ($this->presets as $id => $config) {
            if (!is_array($config)) {
                continue;
            }
            $this->built[(string) $id] = new Preset(
                (string) $id,
                (string) ($config['label'] ?? $id),
                array_map('intval', $config['positions'] ?? []),
                array_values(array_map('strval', $config['hidden'] ?? []))
            );
        }

        return $this->built;
    }

    /**
     * @return string|null
     */
    private function storedId(): ?string
    {
        $extra = $this->authSession->getUser()?->getExtra();

        return is_array($extra) && is_string($extra[self::EXTRA_KEY] ?? null) ? $extra[self::EXTRA_KEY] : null;
    }

    /**
     * @param string $id
     * @return void
     */
    private function store(string $id): void
    {
        $user = $this->authSession->getUser();
        if ($user === null) {
            return;
        }
        $extra = $user->getExtra() ?: [];
        $extra[self::EXTRA_KEY] = $id;
        // saveExtra only writes the table; the session's user copy is what the next request reads.
        $user->setExtra($extra);
        $user->saveExtra($extra);
    }
}
