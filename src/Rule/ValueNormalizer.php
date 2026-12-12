<?php

declare(strict_types=1);

namespace Catlyn\DataQualityBundle\Rule;

use Catlyn\Model\DataObject\Data\Hotspotimage;
use Catlyn\Model\DataObject\Data\ImageGallery;
use Catlyn\Model\DataObject\Data\InputQuantityValue;
use Catlyn\Model\DataObject\Data\Link;
use Catlyn\Model\DataObject\Data\QuantityValue;
use Catlyn\Model\DataObject\Data\Video;
use Catlyn\Model\DataObject\Fieldcollection;
use Catlyn\Model\Element\ElementInterface;

/**
 * Turns Catlyn field values into something rules can compare.
 */
final class ValueNormalizer
{
    public static function isEmpty(mixed $value): bool
    {
        if ($value === null || $value === false) {
            return $value === null;
        }
        if (is_string($value)) {
            return trim(strip_tags($value)) === '' && !preg_match('/<img\s/i', $value);
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!self::isEmpty($item)) {
                    return false;
                }
            }

            return true;
        }
        if ($value instanceof ElementInterface || $value instanceof \DateTimeInterface) {
            return false;
        }
        if ($value instanceof QuantityValue || $value instanceof InputQuantityValue) {
            return $value->getValue() === null || $value->getValue() === '';
        }
        if ($value instanceof Link) {
            return trim((string) $value->getHref()) === '';
        }
        if ($value instanceof Hotspotimage) {
            return $value->getImage() === null;
        }
        if ($value instanceof ImageGallery) {
            return count(array_filter($value->getItems() ?? [], static fn ($i) => $i instanceof Hotspotimage && $i->getImage())) === 0;
        }
        if ($value instanceof Video) {
            return $value->getData() === null || $value->getData() === '';
        }
        if ($value instanceof Fieldcollection) {
            return count($value->getItems()) === 0;
        }
        if ($value instanceof \Countable) {
            return count($value) === 0;
        }

        return false;
    }

    /** Scalar or array view of a value for comparisons. */
    public static function scalar(mixed $value): mixed
    {
        if ($value instanceof QuantityValue || $value instanceof InputQuantityValue) {
            return $value->getValue();
        }
        if ($value instanceof Link) {
            return $value->getHref();
        }
        if ($value instanceof ElementInterface) {
            return $value->getFullPath();
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DateTimeInterface::ATOM);
        }
        if (is_array($value)) {
            return array_map(self::scalar(...), $value);
        }
        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        return $value;
    }

    public static function toNumber(mixed $value): ?float
    {
        $value = self::scalar($value);
        if (is_bool($value)) {
            return $value ? 1.0 : 0.0;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value)) {
            $normalized = str_replace([' ', "\u{00A0}"], '', trim($value));
            if (preg_match('/^-?\d+,\d+$/', $normalized)) {
                $normalized = str_replace(',', '.', $normalized);
            }

            return is_numeric($normalized) ? (float) $normalized : null;
        }

        return null;
    }

    public static function toDate(mixed $value): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }
        if (is_int($value)) {
            return (new \DateTimeImmutable())->setTimestamp($value);
        }
        if (is_string($value) && trim($value) !== '') {
            try {
                return new \DateTimeImmutable($value);
            } catch (\Exception) {
                return null;
            }
        }

        return null;
    }

    public static function toText(mixed $value): string
    {
        $value = self::scalar($value);
        if (is_array($value)) {
            return implode(' ', array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $value));
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : '';
    }

    public static function plainText(mixed $value): string
    {
        // closing a paragraph or list item ends a word, an inline tag such as <b> does not
        $html = (string) preg_replace('~</?(?:p|div|br|li|ul|ol|dl|dt|dd|h[1-6]|table|tr|td|th|blockquote|section|article|pre|hr)\b[^>]*>~i', ' ', self::toText($value));
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Lists stay lists; single values become one-item lists. */
    public static function items(mixed $value): array
    {
        if (is_array($value)) {
            return array_values($value);
        }
        if ($value instanceof Fieldcollection) {
            return $value->getItems();
        }
        if ($value instanceof ImageGallery) {
            return $value->getItems() ?? [];
        }

        return $value === null ? [] : [$value];
    }
}
