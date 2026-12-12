<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule\Type;

use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;
use Catlyn\DataQualityBundle\Rule\ValueNormalizer;
use Catlyn\Model\Asset;

final class ImageRule extends AbstractRuleType
{
    public function getType(): string
    {
        return 'image_quality';
    }

    public function getLabel(): string
    {
        return 'Image quality';
    }

    public function getDescription(): string
    {
        return 'Checks resolution, file type and size of linked images, e.g. at least 1000 × 1000 px for marketplaces.';
    }

    public function getCategory(): string
    {
        return 'Media';
    }

    public function getOptionFields(): array
    {
        return [
            OptionField::make('min_width', 'Minimum width (px)', OptionField::INTEGER)->default(1000),
            OptionField::make('min_height', 'Minimum height (px)', OptionField::INTEGER)->default(1000),
            OptionField::make('formats', 'Allowed file types', OptionField::TAGS)->default(['jpg', 'jpeg', 'png', 'webp'])->advanced(),
            OptionField::make('max_size_mb', 'Maximum file size (MB)', OptionField::NUMBER)->advanced(),
            OptionField::make('require_alt', 'Alt text required (asset metadata "alt")', OptionField::BOOLEAN)->default(false)->advanced(),
        ];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        $images = [];
        foreach (ValueNormalizer::items($value) as $item) {
            $element = RelationCountRule::unwrap($item);
            if ($element instanceof Asset\Image) {
                $images[] = $element;
            }
        }
        if ($images === []) {
            return RuleOutcome::notApplicable();
        }

        $problems = [];
        $good = 0;
        foreach ($images as $image) {
            $issue = $this->check($image, $options, $context->locale);
            if ($issue === null) {
                ++$good;
            } else {
                $problems[] = sprintf('%s: %s', $image->getFilename(), $issue);
            }
        }

        if ($problems === []) {
            return RuleOutcome::pass();
        }

        return RuleOutcome::partial($good / count($images), $this->message($context, '{field}: {problems}', [
            '{problems}' => implode('; ', array_slice($problems, 0, 3)).(count($problems) > 3 ? sprintf(' (+%d more)', count($problems) - 3) : ''),
        ]));
    }

    private function check(Asset\Image $image, array $options, ?string $locale): ?string
    {
        $minW = (int) ($options['min_width'] ?? 0);
        $minH = (int) ($options['min_height'] ?? 0);
        $width = (int) $image->getWidth();
        $height = (int) $image->getHeight();
        if (($minW && $width < $minW) || ($minH && $height < $minH)) {
            return sprintf('%d × %d px, needs at least %d × %d px', $width, $height, $minW, $minH);
        }

        $formats = array_map(static fn ($f) => ltrim(mb_strtolower((string) $f), '.'), (array) ($options['formats'] ?? []));
        $ext = mb_strtolower(pathinfo((string) $image->getFilename(), PATHINFO_EXTENSION));
        if ($formats && !in_array($ext, $formats, true)) {
            return sprintf('file type .%s is not allowed (use %s)', $ext, implode(', ', $formats));
        }

        $maxMb = (float) ($options['max_size_mb'] ?? 0);
        if ($maxMb > 0) {
            $size = (int) $image->getFileSize();
            if ($size > $maxMb * 1024 * 1024) {
                return sprintf('%.1f MB, maximum is %s MB', $size / 1048576, $maxMb);
            }
        }

        if (!empty($options['require_alt']) && trim((string) $image->getMetadata('alt', $locale)) === '') {
            return 'alt text is missing';
        }

        return null;
    }
}
