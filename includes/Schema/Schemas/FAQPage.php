<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\Schema;
use XeniosSEO\Schema\Core\SchemaBlueprint;
use XeniosSEO\Schema\Core\SchemaField;
use XeniosSEO\Schema\Enums\FieldPlacement;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;

/**
 * Defines and assembles a Schema.org FAQPage node.
 *
 * FAQPage is intentionally mapping-driven. It does not know where questions
 * come from; the resolver provides already-resolved question/answer data.
 */
final class FAQPage extends Schema
{
    public static function slug(): string
    {
        return 'faq_page';
    }

    public static function type(): string
    {
        return 'FAQPage';
    }

    public static function label(): string
    {
        return __('FAQPage', 'xenios-seo');
    }

    public static function blueprint(): SchemaBlueprint
    {
        return new SchemaBlueprint(
            slug: self::slug(),
            type: self::type(),
            label: self::label(),
            adminSelectable: self::isAdminSelectable(),
            fields: [
                new SchemaField(
                    key: 'mainEntity',
                    label: __('Questions', 'xenios-seo'),
                    type: FieldValueType::ObjectList,
                    google: Importance::Optional,
                    schemaorg: Importance::Recommended,
                    placement: FieldPlacement::Primary,
                    schema: Question::slug(),
                    loopable: true,
                    children: Question::blueprint()->fields,
                    description: __('The list of questions and answers shown on the page. FAQ rich results are no longer offered by Google.', 'xenios-seo')
                ),
            ]
        );
    }

    /**
     * Validate resolved FAQPage data.
     *
     * @param array<string, mixed> $data
     * @return array<int, string>
     */
    public function validate(array $data): array
    {
        $errors = [];

        if (empty($data['mainEntity']) || ! is_array($data['mainEntity'])) {
            $errors[] = 'FAQPage requires at least one question.';
            return $errors;
        }

        foreach ($data['mainEntity'] as $index => $question) {
            if (! is_array($question)) {
                $errors[] = sprintf('FAQPage question #%d is invalid.', $index + 1);
                continue;
            }

            $questionErrors = (new Question())->validate($question);

            foreach ($questionErrors as $error) {
                $errors[] = sprintf('FAQPage question #%d: %s', $index + 1, $error);
            }
        }

        return $errors;
    }

    /**
     * Assemble FAQPage JSON-LD from resolved data.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function assemble(array $data): ?array
    {
        if ($this->validate($data) !== []) {
            return null;
        }

        $questions = [];

        foreach ($data['mainEntity'] as $questionData) {
            $question = $this->nested(new Question(), $questionData);

            if ($question !== null) {
                $questions[] = $question;
            }
        }

        if ($questions === []) {
            return null;
        }

        return [
            '@context'   => 'https://schema.org',
            '@type'      => self::type(),
            'mainEntity' => $questions,
        ];
    }
}
