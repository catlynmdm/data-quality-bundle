<p align="center">
  <picture>
    <source srcset="./docs/brand/catlyn-logo-dark-bg.svg" media="(prefers-color-scheme: dark)" />
    <img src="./docs/brand/catlyn-logo-light-bg.svg" alt="Catlyn" width="300" />
  </picture>
</p>

<h1 align="center">Data Quality Bundle</h1>

<h3 align="center">Weighted data quality rules and scores for Catlyn products and master data</h3>

<p align="center">
  <img src="https://img.shields.io/badge/version-1.0.0-2ea44f" alt="Version 1.0.0" />
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-GPLv3-2ea44f" alt="GPLv3" /></a>
  <img src="https://img.shields.io/badge/PHP-8.4%2B-777BB4?logo=php&logoColor=white" alt="PHP 8.4 or newer" />
  <img src="https://img.shields.io/badge/Catlyn-1.x-1d4ed8" alt="Catlyn 1.x" />
  <img src="https://img.shields.io/badge/Symfony-7.4-000000?logo=symfony" alt="Symfony 7.4" />
  <img src="https://img.shields.io/badge/tests-18%20passing-2ea44f" alt="18 unit tests" />
</p>

<p align="center">
  <a href="https://github.com/catlynmdm/catlyn"><b>Catlyn</b></a> ·
  <a href="https://docs.catlyn.io"><b>Documentation</b></a> ·
  <a href="https://catlyn.io"><b>Website</b></a> ·
  <a href="mailto:hello@catlyn.io"><b>hello@catlyn.io</b></a>
</p>

<p align="center">
  <img src="docs/screenshots/overview.png" alt="Data Quality overview: average score, score distribution, 90 day trend and the rules that fail most often" width="900" />
</p>

Completeness tells you whether a field is filled. This bundle also checks whether the value is right. You set up a quality profile for a class, add rules such as "EAN has a valid check digit" or "price is between 1 and 10,000", give each rule a weight, and every object gets a score from 0 to 100, overall and per language. Everything is set up in the UI, and the bundle is open source under GPLv3 like Catlyn itself.

## Why this bundle

| | | |
| --- | --- | --- |
| ✅ | **Set up in the UI** | A three step wizard with starter rules suggested from the class definition. No YAML. |
| ✅ | **16 rule types** | Required, data type, enum, alphanumeric, regex, length, ranges, GTIN/EAN, relations, images, conditional, compare, unique, custom PHP |
| ✅ | **Weights in percent** | Each rule shows its share of the score; one click scales all weights to 100 |
| ✅ | **Per language** | Localized fields are checked per language, with a score for each |
| ✅ | **In four languages** | The app speaks English, German, French and Italian, following the user's Catlyn language; class and field names use the admin translations |
| ✅ | **Publish gate** | Blocking rules and a minimum score stop incomplete objects from going live |
| ✅ | **Both UIs** | Main menu and object tab in the classic `/admin`, iframe and JSON API for the new frontend |
| ✅ | **Big catalogs** | Stored scores, batched recalculation through Symfony Messenger, indexed report tables |
| ✅ | **No outside calls** | Fonts and icons ship with the bundle; nothing loads from a CDN |

## Screenshots

<table>
  <tr>
    <td width="50%"><img src="docs/screenshots/rules-and-weights.png" alt="Rules of a profile with weights and share of score" /><br /><sub><b>Rules and weights</b>: each rule's share of the score, blocking rules and on/off switches</sub></td>
    <td width="50%"><img src="docs/screenshots/add-rule.png" alt="Add rule panel for a number range rule" /><br /><sub><b>Add rule</b>: pick a check, a field and a weight, then test it on an object</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/objects.png" alt="Object list with scores and filters" /><br /><sub><b>Objects</b>: every object's score, with filters, sorting and CSV export</sub></td>
    <td width="50%"><img src="docs/screenshots/object-tab.png" alt="Data Quality tab on an object" /><br /><sub><b>Object tab</b>: what to fix on one object, per rule and language</sub></td>
  </tr>
  <tr>
    <td width="50%"><img src="docs/screenshots/new-profile.png" alt="New profile wizard" /><br /><sub><b>New profile</b>: name, class, languages and targets, starter rules</sub></td>
    <td width="50%"><img src="docs/screenshots/change-history.png" alt="Change history of profiles and rules" /><br /><sub><b>Change history</b>: who changed which profile or rule, and when</sub></td>
  </tr>
</table>

## Requirements

- PHP 8.4, 8.5 or 8.6
- Catlyn 1.x (`catlyn/catlyn` and `catlyn/admin-ui-classic-bundle`), Symfony 7.4
- MySQL 8 or MariaDB 10.6+
- A Messenger worker for large recalculations (recommended)

## Install

1. Add the bundle:

   ```bash
   composer require catlyn/data-quality-bundle
   ```

2. Enable it in `config/bundles.php`:

   ```php
   Catlyn\DataQualityBundle\CatlynDataQualityBundle::class => ['all' => true],
   ```

3. Install it. This creates the tables and the two permissions:

   ```bash
   bin/console catlyn:bundle:install CatlynDataQualityBundle
   bin/console assets:install public --symlink --relative
   bin/console cache:clear
   ```

4. Give people access in Settings › Users / Roles:
   - `catlyn_dq_view`: see scores, reports and the object tab.
   - `catlyn_dq_manage`: create and change profiles and rules, recalculate, import and export.

   Admins have both.

5. Start a worker for queued recalculations (add it to Supervisor or systemd like your other workers):

   ```bash
   bin/console messenger:consume catlyn_data_quality --time-limit=3600 --memory-limit=512M
   ```

The routes load by themselves from `config/catlyn/routing.yaml`. The app is at `/admin/catlyn/data-quality`. Because it sits under `/admin`, the admin login, session and firewall protect it.

Database changes in later versions come as Doctrine migrations:

```bash
bin/console doctrine:migrations:migrate --prefix='Catlyn\DataQualityBundle\Migrations'
```

## Getting started

1. Open **Data Quality › Quality profiles** in the classic admin, or go to `/admin/catlyn/data-quality`.
2. Select **New profile**, name it (for example "Webshop readiness"), pick the class and the languages.
3. Tick the suggested starter rules and select **Create profile**.
4. Add more rules with **Add rule**: pick the check, the field and the weight (Low 5, Normal 10, High 20, Critical 40, or any number). Use **Test on an object** to try a rule before you save it.
5. Select **Calculate scores**. Up to `sync_recalculate_limit` objects run right away, more are queued for the worker.

From then on, scores update when an object is saved.

## Rule types

| Type | What it checks |
| --- | --- |
| Required | The field has a value. Lists and relations can need a minimum number of items. |
| Data type | Text, whole number, decimal, yes/no, date, email, URL, JSON, UUID or hex colour. |
| Allowed values (enum) | The value is one of a list, or is not one of a blocked list. |
| Alphanumeric | Only letters and digits, with optional spaces, extra characters, letter case and a letters-and-digits mix. |
| Pattern (regex) | Matches, or must not match, a regular expression. |
| Length / word count | Minimum and maximum characters, words or list items. HTML is ignored. Partial credit optional. |
| Numeric range | Between a minimum and maximum, optionally exclusive or whole numbers only. |
| Date range | Between two dates. Accepts fixed dates and relative ones such as `today` or `-1 year`. |
| GTIN / EAN | Length and check digit of GTIN-8, UPC-A, EAN-13 and GTIN-14. |
| Forbidden words | No placeholder or banned words, whole words or anywhere. |
| Relation count | Number of linked objects, assets or documents, optionally only published ones or of one class. |
| Image quality | Minimum width and height, file formats, file size and alt text. |
| Conditional | If one field meets a condition, another field must meet one too. |
| Compare fields | One field compared with another, for example sale price below list price. |
| Unique | No other object of the class has the same value. |
| Custom service | A check written in PHP, see below. |

Every rule can have a weight, a blocking flag, a language scope (auto, each language, or not localized), a list of languages and a custom error message. `{field}` in the message is replaced by the field label.

Every rule can have a weight, a blocking flag, a language scope (auto, each language, or not localized), a list of languages and a custom error message. `{field}` in the message is replaced by the field label.

<details>
<summary>Field paths for bricks, field collections and the classification store</summary>

Rules point to a field with a path. The UI builds these for you.

| Path | Field |
| --- | --- |
| `name` | A plain or localized field |
| `brick:{brickField}.{BrickType}.{field}` | A field in an object brick |
| `collection:{fieldcollectionField}.{Type}.{field}` | A field in all items of a field collection |
| `classification:{storeField}.{groupId}.{keyId}` | A classification store key |

</details>

## Custom rules

There are two ways to add your own checks. Both are plain Symfony services and are picked up by autoconfiguration.

**A new rule type** (works on one field value, shows up in the type picker):

```php
use Catlyn\DataQualityBundle\Rule\AbstractRuleType;
use Catlyn\DataQualityBundle\Rule\OptionField;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;

final class HsCodeRule extends AbstractRuleType
{
    public function getType(): string { return 'hs_code'; }
    public function getLabel(): string { return 'Customs tariff code'; }
    public function getDescription(): string { return 'A valid 6 to 10 digit HS code.'; }
    public function getCategory(): string { return 'Format'; }
    public function requiresField(): bool { return true; }

    public function getOptionFields(): array
    {
        return [OptionField::make('digits', 'Digits', OptionField::INTEGER)->default(8)];
    }

    public function evaluate(mixed $value, array $options, RuleContext $context): RuleOutcome
    {
        return preg_match('/^\d{'.(int) $options['digits'].'}$/', (string) $value)
            ? RuleOutcome::pass()
            : RuleOutcome::fail($context->label().' must have '.$options['digits'].' digits.');
    }
}
```

**An object check** (sees the whole object, for ERP lookups or checks across objects). It appears under the "Custom service" rule type:

```php
use Catlyn\DataQualityBundle\Rule\ObjectRuleInterface;
use Catlyn\DataQualityBundle\Rule\RuleContext;
use Catlyn\DataQualityBundle\Rule\RuleOutcome;

final class ErpStockRule implements ObjectRuleInterface
{
    public function __construct(private readonly ErpClient $erp) {}

    public function getName(): string { return 'erp_stock'; }
    public function getLabel(): string { return 'Stock is available in ERP'; }
    public function getOptionFields(): array { return []; }
    public function getSupportedClassIds(): ?array { return ['PROD']; }

    public function check(RuleContext $context, array $options): RuleOutcome
    {
        $stock = $this->erp->stockFor((string) $context->getValue('sku'));

        return $stock > 0 ? RuleOutcome::pass() : RuleOutcome::fail('No stock in ERP.');
    }
}
```

`RuleOutcome::partial($ratio, $message)` gives partial credit. `RuleOutcome::notApplicable()` leaves the rule out of the score for that object. An exception in a rule is logged and the rule is skipped, so one broken check never stops scoring.

## How the score works

```
score = sum(weight × result) / sum(weight) × 100
```

Only active rules that apply to the object count. A result is 1 for a pass, 0 for a fail and in between for partial credit. A localized rule's result is the average over the profile's languages, and each language also gets its own score.

An object **passes** when its score reaches the profile's pass target. If the profile has **block publishing** on, an object can't be published while a blocking rule fails or its score is below the publishing minimum.

Imports can skip the publish gate for one run:

```php
$gate->withoutEnforcement(fn () => $importer->run());
```

`$gate` is `Catlyn\DataQualityBundle\Service\QualityGate`. In console commands and workers the gate is off unless `enforce_in_cli` is true.

## Configuration

All settings are optional.

```yaml
# config/packages/catlyn_data_quality.yaml
catlyn_data_quality:
    recalculate_on_save: sync        # sync, async or off
    enforce_publish_threshold: true  # global switch for "block publishing"
    enforce_in_cli: false            # also block publishing in commands and workers
    batch_size: 200                  # objects per batch when recalculating
    sync_recalculate_limit: 1000     # "Calculate scores" runs inline up to this many objects
    snapshot_retention_days: 365     # how long daily trend data is kept
    transport_dsn: 'doctrine://default?queue_name=catlyn_data_quality'
    object_url_template: ~           # e.g. '/app/products/{id}'; empty opens the classic admin
```

<details>
<summary>Console commands</summary>

```bash
# all active profiles, or narrow it down
bin/console catlyn:data-quality:recalculate
bin/console catlyn:data-quality:recalculate --profile-id=1 --only-stale
bin/console catlyn:data-quality:recalculate --class=Product --async
bin/console catlyn:data-quality:recalculate --object=123 --object=456

# move profiles between staging and production
bin/console catlyn:data-quality:export-config > data-quality.json
bin/console catlyn:data-quality:import-config data-quality.json
```

The maintenance job (`bin/console catlyn:maintenance`) records a daily snapshot for the trend chart and removes old ones.

</details>

<details>
<summary>Showing the score in the object grid</summary>

Add a **Calculated value** field to the class with the calculator `@catlyn_data_quality.score_calculator`. It shows the stored score of the first active profile. Name the field with a `_p{ID}` suffix (for example `qualityScore_p3`) to show the score of profile 3. The grid can then sort and filter by score.

</details>

<details>
<summary>Showing the screens in the new Catlyn frontend, and the JSON API</summary>

Load the app in an iframe. `embed=1` hides the top bar's brand and user name, `theme` sets `light`, `dark` or `auto`:

```html
<iframe src="/admin/catlyn/data-quality?embed=1&theme=auto#/overview"></iframe>
<iframe src="/admin/catlyn/data-quality/object/123?theme=auto"></iframe>
```

Pages: `#/overview`, `#/profiles`, `#/profiles/new`, `#/profiles/{id}`, `#/objects`, `#/history`, `#/transfer`. After saving an object, post `{type: 'catlyn-dq-refresh'}` to the object frame to reload its score.

Set `object_url_template` so links to objects open your frontend instead of the classic admin.

All endpoints are under `/admin/catlyn/data-quality/api` and need an admin session. Requests that change data need the `X-Catlyn-DQ-Token` header (from the page's boot data) and the admin `X-Catlyn-Csrf-Token`. Errors come back as `{"error": "...", "errors": {"field": "..."}}` with status 400, 403, 404 or 422.

| Method and path | Purpose |
| --- | --- |
| `GET /meta` | Rule types and their options, classes, languages, permissions |
| `GET /classes/{classId}/fields` | Fields of a class with labels and paths |
| `GET /classes/{classId}/suggestions` | Suggested starter rules |
| `GET /classes/{classId}/objects?q=` | Object search for the rule tester |
| `GET, POST /profiles` | List or create profiles (create can include `rules`) |
| `GET, PUT, DELETE /profiles/{id}` | Read, change or delete a profile |
| `POST /profiles/{id}/duplicate` | Copy a profile |
| `POST /profiles/{id}/rules` | Add one rule, or several with `{"rules": [...]}` |
| `POST /profiles/{id}/rules/validate` | Check a rule without saving |
| `POST /profiles/{id}/rules/test` | Run a rule on one object |
| `POST /profiles/{id}/rules/reorder` | Save the rule order |
| `POST /profiles/{id}/normalize-weights` | Scale weights to 100 |
| `PUT, DELETE /rules/{id}` | Change or delete a rule |
| `POST /profiles/{id}/recalculate` | Recalculate now or queue it |
| `GET /profiles/{id}/dashboard` | Overview data |
| `GET /profiles/{id}/objects` | Object scores with filters, sorting and paging |
| `GET /profiles/{id}/export.csv` | CSV export of object scores |
| `GET /objects/{id}/quality` | Live check of one object |
| `POST /objects/{id}/recalculate` | Recalculate and store one object |
| `GET /audit` | Change history |
| `GET /config/export`, `POST /config/import` | Move profiles between systems |

</details>

<details>
<summary>Performance notes and database tables</summary>

- Scoring one object reads only the fields its rules use. Saving an object adds a few milliseconds per profile in `sync` mode. Use `async` for heavy imports.
- When rules change, scores are marked stale rather than recalculated in the request. "Calculate scores" or the command refreshes them.
- Reports read from `catlyn_dq_score` and `catlyn_dq_failure`, which are indexed by profile, score and rule. They don't load objects.
- The worker processes objects in batches and clears Catlyn's runtime cache between batches to keep memory flat.
- The unique rule runs one indexed query per value. Add an index on that column in the class's query table for big classes.

| Table | Holds |
| --- | --- |
| `catlyn_dq_profile` | Profiles |
| `catlyn_dq_rule` | Rules |
| `catlyn_dq_score` | Score per object and profile, plus per language |
| `catlyn_dq_failure` | Failing rules per object, for reports and filters |
| `catlyn_dq_snapshot` | Daily averages for the trend chart |
| `catlyn_dq_audit` | Change history |

Uninstalling removes the tables and permissions.

</details>

## Compatibility

Version 1.x is written for Catlyn 1.x and uses its `Catlyn\` namespaces, the `catlyn:*` console commands and the classic admin's `catlyn.*` JavaScript API. Catlyn is a fork of Pimcore 11.5, so the bundle does not run on Pimcore itself without renaming those back.

## Tests

```bash
composer install
vendor/bin/phpunit
```

The unit tests cover the rule types, the comparison operators, field paths and the weighted score. They run without a database.

## Third-party assets

The UI uses the [Inter](https://github.com/rsms/inter) typeface (SIL Open Font License 1.1) and [Lucide](https://github.com/lucide-icons/lucide) icons (ISC), both served from `public/vendor/`, and the Catlyn mark from Catlyn's [brand kit](https://github.com/catlynmdm/catlyn/tree/main/branding). Versions and full license texts are in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md).

## Resources

| | |
| --- | --- |
| [Catlyn](https://github.com/catlynmdm/catlyn) | The open-source PIM, MDM, DAM and CMS this bundle is for |
| [Documentation](https://docs.catlyn.io) | Install, use, configure and extend Catlyn |
| [Changelog](CHANGELOG.md) | What changed in each version |
| [Ecommerce Bundle](https://github.com/catlynmdm/ecommerce-bundle) | Cart, checkout, payment and orders for Catlyn |

Catlyn is maintained by [Vezo Labs](https://vezolabs.com/), which also offers support plans, connectors and training.

## License

GPL-3.0-or-later. See [LICENSE](LICENSE).

© 2026 Catlyn Contributors
