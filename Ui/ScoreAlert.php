<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\FeinwerkCampaignScore\Ui;

use Piwik\DataTable;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Arrival;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Finding;
use Piwik\Plugins\FeinwerkCampaignScore\Check\Result;

/**
 * The alert on a score drop inside Matomo's email report: when the score of the period fell by DROP_POINTS or more
 * against the period before, the score's section moves to the top of the email and its heading says so in one short line
 * (the score before is a row of its table), as it does for a rise of as much; new findings are marked in the findings list,
 * and for people a clean website says that it is one. The section's scores
 * carry their percent sign in HTML and PDF (Matomo's emails add one only to rates), and it has no graph (Matomo's graph
 * draws a period without campaign visits as 0 %). For people it says why the score changed, as the score card does. Every
 * finding names its problem and suggestion. No mail of its own, no setting: only people who chose the Campaign Score email
 * get it.
 * Called from the event ScheduledReports.processReports. Pure apart from the tables it is given.
 */
final class ScoreAlert
{
    /** from this drop on (points, compared like the score card: whole points) the email leads with the alert */
    public const DROP_POINTS = 5;

    /**
     * In a PDF the value of a finding gets at most this many characters, so its problem and suggestion fit: Matomo's PDF
     * report cuts every label after a fixed length (135 characters).
     */
    public const PDF_VALUE_LENGTH = 40;
    /** Matomo's cut: whether the value still arrives, the last part of the label, is left out where it would be cut */
    private const PDF_LABEL_LENGTH = 135;
    /** the small line in the HTML email under a finding and under a name of the score's section, readable on the grey of every second row, too */
    private const DETAILS_STYLE = 'font-size: 13px; color: #5c5c5c;';
    /** in that line the value to use instead: as dark as the value above it */
    private const SUGGESTION_STYLE = 'color: #0d0d0d; word-break: break-word;';
    /** and that a value stopped arriving: the green of the findings table */
    private const STOPPED_STYLE = 'color: #2e7d32;';
    /** in one piece where a line has room for it */
    private const PIECE_STYLE = 'display: inline-block;';
    /** a long name in a finding or in "Why it changed" breaks inside where a phone has no room for it, or it pushes the numbers out of view */
    private const VALUE_STYLE = 'word-break: break-word;';

    /** the column of the share of all visits that Matomo adds to a report with visits */
    private const PERCENT_OF_TOTAL = 'nb_visits_percent_of_total';

    /** the row that says what is still to fix */
    private const OPEN = 'open_findings';

    /** the row that says why the score changed (HTML, PDF) */
    private const CAUSE = 'fwcs_cause';

    /** the columns of the score's section that are scores, 0 to 100 */
    private const SCORE_COLUMNS = ['score', 'previous_score', 'score_name', 'score_source', 'score_medium'];

    /**
     * Whether people read the numbers of this email: its format is HTML or PDF (the report's "format"; the event's own
     * output parameter is how the report is delivered, 1 to 4). CSV and TSV keep the plain numbers.
     *
     * @param mixed $report the scheduled report as Matomo passes it to ScheduledReports.processReports
     */
    public static function forPeople($report): bool
    {
        return is_array($report) && in_array((string) ($report['format'] ?? ''), ['html', 'pdf'], true);
    }

    /**
     * The most characters of a finding's value in this email: PDF_VALUE_LENGTH in a PDF, else the whole value.
     *
     * @param mixed $report the scheduled report as Matomo passes it to ScheduledReports.processReports
     */
    public static function valueLength($report): ?int
    {
        return is_array($report) && ($report['format'] ?? '') === 'pdf' ? self::PDF_VALUE_LENGTH : null;
    }

    /** The drop in whole points when it is DROP_POINTS or more, else null (also without a score or a previous one). */
    public static function drop(?float $score, ?float $previous): ?int
    {
        if ($score === null || $previous === null) {
            return null;
        }
        $drop = (int) round($previous) - (int) round($score);

        return $drop >= self::DROP_POINTS ? $drop : null;
    }

    /**
     * The alert heading of the plain attachments (CSV, TSV), or null without a drop of DROP_POINTS or more (or without a
     * previous score). For people the heading gives the score with the drop beside it (apply()).
     *
     * @param callable(string, array=): string $translate like Piwik::translate(string $key, array $args = [])
     * @param callable(int|float): string $formatNumber
     */
    public static function heading(?float $score, ?float $previous, callable $translate, callable $formatNumber): ?string
    {
        $drop = self::drop($score, $previous);

        return $drop === null ? null : $translate('FeinwerkCampaignScore_AlertDrop', [$formatNumber($drop)]);
    }

    /**
     * Changes the email's processed reports: for people the score's section heading gives the score, with the change
     * after a drop, which moves the section to the top (CSV and TSV: the alert heading); new findings marked. Only the
     * plugin's own sections are touched, the order of the others is kept.
     *
     * @param array<int, array<string, mixed>> $processedReports entries of API.getProcessedReport
     * @param callable(string, array=): string $translate
     * @param (callable(int|float): string)|null $formatScore a score 0 to 100 with its percent sign (whole percent); null
     *        keeps the plain numbers (CSV, TSV)
     * @param callable(int|float): string $formatNumber
     * @param (callable(int|float): string)|null $formatPoints the points of a finding with at most one decimal; with it
     *        they read "+ 13.2" as on screen (HTML, PDF), null keeps the plain numbers (CSV, TSV)
     * @param int|null $valueLength the most characters of a finding's value before its problem (PDF_VALUE_LENGTH for a
     *        PDF), null for the whole value
     * @param (callable(DataTable): ?array<string, mixed>)|null $analysisOf the analysis the table of the score or the findings
     *        comes from (Data/AnalysisRegistry::ofTable()): its result says why the score changed, which fields were checked and
     *        whether everything is clean, its arrivals whether the values still arrive
     * @return array<int, array<string, mixed>>
     */
    public static function apply(array $processedReports, callable $translate, ?callable $formatScore, callable $formatNumber, ?callable $formatPoints = null, ?int $valueLength = null, ?callable $analysisOf = null): array
    {
        $scoreIndex = null;
        $findingsIndex = null;
        foreach ($processedReports as $index => $processed) {
            $metadata = $processed['metadata'] ?? [];
            if (($metadata['module'] ?? '') !== 'FeinwerkCampaignScore') {
                continue;
            }
            if (($metadata['action'] ?? '') === 'getScore') {
                $scoreIndex = $index;
            }
            if (($metadata['action'] ?? '') === 'getFindings') {
                $findingsIndex = $index;
                self::describe($processed, $translate, $formatPoints !== null, $valueLength);
                self::markNew($processed, $translate('FeinwerkCampaignScore_NewBadge'), $translate);
                self::roundPoints($processed, $formatPoints);
                // for people the findings keep value, visits and points: the share of all visits that Matomo adds
                // takes the room the value needs on a phone (CSV and TSV keep it)
                if ($formatPoints !== null) {
                    $processedReports[$index] = self::withoutColumn($processedReports[$index], self::PERCENT_OF_TOTAL);
                }
            }
        }
        // the score of the period, from the table of either section
        $source = $processedReports[$scoreIndex ?? $findingsIndex ?? -1]['reportData'] ?? null;
        $analysis = $analysisOf !== null && $source instanceof DataTable ? $analysisOf($source) : null;
        $result = $analysis['result'] ?? null;
        $arrivals = $analysis['arrivals'] ?? [];
        // a clean website, for people: the findings say it in place of Matomo's "There is no data for this report.", which
        // would read as if something were wrong, also in an email without the score
        $isClean = $formatScore !== null && $result !== null && self::isClean($result);
        if ($isClean && $findingsIndex !== null) {
            $processedReports[$findingsIndex] = self::withCleanRow($processedReports[$findingsIndex], $result, $translate, $valueLength !== null);
        }
        if ($scoreIndex === null) {
            return $processedReports;
        }
        // the section's own name: "over time" no more, the email shows the period's table without a graph
        $processedReports[$scoreIndex]['metadata']['name'] = $translate('FeinwerkCampaignScore_ScoreMetric');
        // no graph for the score: Matomo's email graph draws a period without campaign visits as 0 %, which reads as a
        // score of 0 (the report's own graph leaves a gap); the table keeps the score and the period before
        $processedReports[$scoreIndex]['displayGraph'] = false;
        $processedReports[$scoreIndex]['displayTable'] = true;
        $row = ($processedReports[$scoreIndex]['reportData'] ?? null) instanceof DataTable
            ? $processedReports[$scoreIndex]['reportData']->getFirstRow()
            : false;
        $number = static function ($value): ?float {
            return is_numeric($value) ? (float) $value : null;
        };
        // Matomo's processed reports show a missing metric as 0: without checked visits there is no score (not 0 %),
        // and a previous score of 0 is a missing one
        $checked = $row ? (int) $number($row->getColumn('checked_visits')) : 0;
        $score = $checked > 0 ? $number($row->getColumn('score')) : null;
        $previous = $row ? $number($row->getColumn('previous_score')) : null;
        $counted = $row ? $number($row->getColumn('new_findings')) : null;
        $missing = [];
        $result = $row ? $result : null;
        // no previous period: Matomo fills both with 0. The result tells it from a previous score that really was 0; without
        // it, that one comes with new findings or is not worth a line
        if ($result !== null ? $result->previousScore === null : !$previous && !$counted) {
            $previous = null;
            $missing = ['previous_score', 'new_findings'];
        }
        if ($checked === 0) {
            $missing = array_merge($missing, ['score', 'score_name', 'score_source', 'score_medium']);
        }
        // a field that was not checked has no clean share, which Matomo shows as 0, too: source and medium before Marketing
        // Campaigns Reporting was activated
        foreach ($result !== null ? ['name', 'source', 'medium'] : [] as $field) {
            if (($result->fieldShares[$field] ?? null) === null) {
                $missing[] = 'score_' . $field;
            }
        }
        // what is still to fix: without findings that cost points there is nothing to say, and where it is not known
        // Matomo shows both numbers as 0, too. For people one row that comes first: "2 of 5" findings that cost points, or
        // "nothing", none of the 5 still arrives; CSV and TSV keep both numbers where they are
        $points = $row && $checked > 0 ? (int) $number($row->getColumn('point_findings')) : 0;
        if ($points === 0) {
            $missing = array_merge($missing, ['open_findings', 'point_findings']);
        } elseif ($row && $formatScore !== null) {
            $open = (int) $number($row->getColumn('open_findings'));
            // the row says already that nothing arrives any more: not once more under the change
            $arrivals = $open === 0 ? [] : $arrivals;
            // "5 of 6" stays on one line beside a long name on a phone
            $row->setColumns([self::OPEN => $open === 0
                ? $translate('FeinwerkCampaignScore_EmailOpenNone')
                : str_replace(' ', "\u{00A0}", $translate('FeinwerkCampaignScore_EmailOpenOf', [$formatNumber($open), $formatNumber($points)])),
            ] + $row->getColumns());
            $stopped = $points === 1 ? $translate('FeinwerkCampaignScore_EmailOpenGoneOne') : $translate('FeinwerkCampaignScore_EmailOpenGone', [$formatNumber($points)]);
            $processedReports[$scoreIndex]['columns'][self::OPEN] = self::explained(
                (string) ($processedReports[$scoreIndex]['columns'][self::OPEN] ?? ''),
                [['text' => $open === 0 ? $stopped : $translate('FeinwerkCampaignScore_MetricPointFindings'), 'isState' => $open === 0]],
                $valueLength !== null,
                $translate
            );
            $missing[] = 'point_findings';
        }
        // a clean website, for people: "New findings: 0" is no row
        if ($isClean) {
            $missing[] = 'new_findings';
        }
        // out of the names and the row: Matomo prints every column of the row with its name from 'columns'
        foreach ($row ? $missing : [] as $column) {
            unset($processedReports[$scoreIndex]['columns'][$column]);
            $row->deleteColumn($column);
        }
        $heading = self::heading($score, $previous, $translate, $formatNumber);
        // for people the section says each number once (CSV and TSV keep every column): the heading carries the score,
        // so its row goes, and without Marketing Campaigns Reporting the campaign name is the only field that is
        // scored, so its clean share is the score again
        if ($row && $formatScore !== null && $score !== null) {
            $names = $processedReports[$scoreIndex]['columns'] ?? [];
            $repeats = ['score'];
            if (!array_key_exists('score_source', $names) && !array_key_exists('score_medium', $names)) {
                $repeats[] = 'score_name';
            }
            foreach ($repeats as $column) {
                unset($processedReports[$scoreIndex]['columns'][$column]);
                $row->deleteColumn($column);
            }
        }
        foreach ($row && $formatScore !== null ? self::SCORE_COLUMNS : [] as $column) {
            $value = $row->getColumn($column);
            if (is_numeric($value)) {
                $row->setColumn($column, $formatScore((float) $value));
            }
        }
        $cause = $formatScore !== null && $score !== null && $previous !== null && $result !== null ? EmailCause::of($result, $translate, $formatNumber, $arrivals) : null;
        if ($cause !== null) {
            $processedReports[$scoreIndex] = self::withCause($processedReports[$scoreIndex], $cause, $translate, $formatNumber, $valueLength !== null);
        }
        // HTML with a name that explains its value
        if ($row && $formatScore !== null && $valueLength === null && ($points > 0 || $cause !== null)) {
            $processedReports[$scoreIndex] = self::withRows($processedReports[$scoreIndex], $row, $translate);
        }
        // for people the heading answers first, the score and, after a drop or a rise of DROP_POINTS or more, the change
        // beside it: "Campaign Score: 78 %", "Campaign Score: 67 % (-11)", "Campaign Score: 83 % (+5)", one short line in
        // every language. Without a score (no campaign visits, or none that could be checked) the section keeps its name and
        // its table no row, so Matomo writes its own "There is no data for this report." under it, in HTML and PDF, instead
        // of a table that reads 0. CSV and TSV keep the name and the table, with the alert heading after a drop
        $drop = self::drop($score, $previous);
        // a rise is a drop the other way round
        $rise = self::drop($previous, $score);
        if ($formatScore !== null && $score !== null) {
            $answer = $formatScore($score);
            if ($drop !== null || $rise !== null) {
                $answer = $translate($drop !== null ? 'FeinwerkCampaignScore_EmailScoreDrop' : 'FeinwerkCampaignScore_EmailScoreRise', [$answer, $formatNumber($drop ?? $rise)]);
            }
            $processedReports[$scoreIndex]['metadata']['name'] = self::labelled($translate('FeinwerkCampaignScore_ScoreMetric'), $answer, $translate);
        } elseif ($formatScore !== null) {
            foreach (['reportData', 'reportMetadata'] as $key) {
                if (($processedReports[$scoreIndex][$key] ?? null) instanceof DataTable) {
                    $processedReports[$scoreIndex][$key]->setRows([]);
                }
            }
        } elseif ($heading !== null) {
            $processedReports[$scoreIndex]['metadata']['name'] = $heading;
        }
        if ($drop === null) {
            return $processedReports;
        }
        // a drop leads the email
        $section = $processedReports[$scoreIndex];
        unset($processedReports[$scoreIndex]);

        return array_merge([$section], array_values($processedReports));
    }

    /**
     * The section with a row that says why the score changed, after the previous period: "Why it changed: new year deals! is
     * new -26 · 4711 gone +17", in place of the bare number of new findings, which stays only where there are some that the row
     * does not speak of. The text stands with the row's name, the change in points is its value: in HTML in small under the
     * name like the details of a finding, so a long campaign name can break and pushes nothing out of a phone's view; in a PDF,
     * which breaks only the name of a row, behind it, where it is too long without whether the cause still arrives, then with
     * numbers for the names.
     *
     * @param array<string, mixed> $processed
     * @param array{parts: list<array{text: string, isState: bool}>, named: string, counted: string, change: int, withNew: bool} $cause
     * @param callable(string, array=): string $translate
     * @param callable(int|float): string $formatNumber
     * @return array<string, mixed>
     */
    private static function withCause(array $processed, array $cause, callable $translate, callable $formatNumber, bool $isPdf): array
    {
        $row = $processed['reportData']->getFirstRow();
        if ($cause['withNew'] || (int) $row->getColumn('new_findings') === 0) {
            unset($processed['columns']['new_findings']);
            $row->deleteColumn('new_findings');
        }
        $name = $translate('FeinwerkCampaignScore_EmailCause');
        $label = self::explained($name, $cause['parts'], $isPdf, $translate);
        foreach ($isPdf ? [$cause['named'], $cause['counted']] : [] as $shorter) {
            $label = mb_strlen($label, 'UTF-8') <= self::PDF_LABEL_LENGTH ? $label
                : self::explained($name, [['text' => $shorter, 'isState' => false]], $isPdf, $translate);
        }
        $processed['columns'][self::CAUSE] = $label;
        // a no-break space after the plus, as with the points of the findings: Matomo would drop the plus of a number
        $value = ($cause['change'] > 0 ? "+\u{00A0}" : '-') . $formatNumber(abs($cause['change']));
        $columns = [];
        foreach ($row->getColumns() as $column => $content) {
            $columns[$column] = $content;
            if ($column === 'previous_score') {
                $columns[self::CAUSE] = $value;
            }
        }
        $row->setColumns($columns);

        return $processed;
    }

    /**
     * The name of a row of the score with what explains its value, as HTML: Matomo prints it so in a PDF and in a table with rows
     * of its own (withRows()). HTML: in small under the name, a PDF: behind it.
     *
     * @param list<array{text: string, isState: bool}> $parts plain text
     * @param callable(string, array=): string $translate
     */
    private static function explained(string $name, array $parts, bool $isPdf, callable $translate): string
    {
        $escape = static function (string $text): string {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        };
        if ($isPdf) {
            return self::labelled($escape($name), $escape(implode(' · ', array_column($parts, 'text'))), $translate);
        }

        return $escape($name) . '<br><span style="' . self::DETAILS_STYLE . ' ' . self::VALUE_STYLE . '">' . self::joined(array_map(static function (array $part) use ($escape): array {
            return ['html' => $part['isState'] ? $escape($part['text']) : self::breakable($escape($part['text'])), 'isState' => $part['isState']];
        }, $parts)) . '</span>';
    }

    /**
     * HTML: parts of a line with a dot between them that never starts a line. A state that needs nothing any more is green with
     * its check mark, "✓ no longer arriving", in one piece with the dot after it where a line has room for it.
     *
     * @param list<array{html: string, isState: bool}> $parts
     */
    private static function joined(array $parts): string
    {
        $line = '';
        foreach ($parts as $position => $part) {
            $dot = $position < count($parts) - 1 ? "\u{00A0}·" : '';
            $line .= ($position > 0 ? ' ' : '') . ($part['isState']
                ? '<span style="' . self::PIECE_STYLE . '"><span style="' . self::STOPPED_STYLE . '">✓' . "\u{00A0}" . $part['html'] . '</span>' . $dot . '</span>'
                : $part['html'] . $dot);
        }

        return $line;
    }

    /**
     * The section of the score as a table with its own rows, a name and a value each. Matomo makes the same table from the one
     * row of numbers, but Matomo 6 encodes the names there, which would print the tags of explained().
     *
     * @param array<string, mixed> $processed
     * @param callable(string, array=): string $translate
     * @return array<string, mixed>
     */
    private static function withRows(array $processed, DataTable\Row $numbers, callable $translate): array
    {
        $rows = new DataTable();
        foreach ($numbers->getColumns() as $column => $value) {
            $name = (string) ($processed['columns'][$column] ?? $column);
            $rows->addRow(new DataTable\Row([DataTable\Row::COLUMNS => [
                'label' => in_array($column, [self::OPEN, self::CAUSE], true) ? $name : htmlspecialchars($name, ENT_QUOTES, 'UTF-8'), 'value' => $value,
            ]]));
        }
        $processed['reportData'] = $rows;
        $processed['reportMetadata'] = new DataTable();
        $processed['columns'] = ['label' => $translate('General_Name'), 'value' => $translate('General_Value')];
        // a report with a dimension is one with rows
        $processed['metadata']['dimension'] = $processed['columns']['label'];

        return $processed;
    }

    /**
     * HTML: a place to break after each underscore, as on screen, before a name breaks elsewhere (VALUE_STYLE). An element, not a
     * hidden character: a copied value stays as it is.
     */
    private static function breakable(string $escaped): string
    {
        return str_replace('_', '_<wbr>', $escaped);
    }

    /**
     * Whether every visit that was checked is clean. Not by the rounded score: a few unclean visits among many make no finding
     * where Matomo's report has their value under "Others".
     */
    private static function isClean(Result $result): bool
    {
        return $result->findings === [] && $result->checkedVisits > 0 && $result->cleanVisits === $result->checkedVisits;
    }

    /**
     * The findings section of a clean website: one row that says so, with the checked campaign visits. In a PDF it keeps the
     * column for the points: a table of two columns starts a new page there.
     *
     * @param array<string, mixed> $processed
     * @param callable(string, array=): string $translate
     * @return array<string, mixed>
     */
    private static function withCleanRow(array $processed, Result $result, callable $translate, bool $isPdf): array
    {
        $data = $processed['reportData'] ?? null;
        if (!$data instanceof DataTable || $data->getRowsCount() > 0) {
            return $processed;
        }
        // Matomo prints a label as HTML
        $text = $translate($result->uncheckedVisits > 0 ? 'FeinwerkCampaignScore_EmailCleanChecked' : 'FeinwerkCampaignScore_EmailClean');
        $data->addRow(new DataTable\Row([DataTable\Row::COLUMNS => [
            'label' => htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), 'nb_visits' => $result->checkedVisits, 'score_gain' => '-',
        ]]));

        // with a row Matomo would draw the graph of an email with graphs, which has nothing to show
        $processed['displayGraph'] = false;
        $processed['displayTable'] = true;

        return $isPdf ? $processed : self::withoutColumn($processed, 'score_gain');
    }

    /**
     * Puts "new" before the label of every finding that was not in the previous period.
     *
     * @param array<string, mixed> $processed
     * @param callable(string, array=): string $translate
     */
    private static function markNew(array $processed, string $badge, callable $translate): void
    {
        $data = $processed['reportData'] ?? null;
        $metadata = $processed['reportMetadata'] ?? null;
        if (!$data instanceof DataTable || !$metadata instanceof DataTable) {
            return;
        }
        // Matomo builds the metadata table row by row with the data: the same position is the same finding
        $rows = array_values($data->getRows());
        foreach (array_values($metadata->getRows()) as $position => $row) {
            if ((int) $row->getColumn('new') === 1 && isset($rows[$position])) {
                $rows[$position]->setColumn('label', self::labelled($badge, (string) $rows[$position]->getColumn('label'), $translate));
            }
        }
    }

    /** "label: text" as each language writes it (French with a no-break space before the colon). */
    private static function labelled(string $label, string $text, callable $translate): string
    {
        return $translate('FeinwerkCampaignScore_EmailLabelled', [$label, $text]);
    }

    /**
     * For people (HTML, PDF) every finding says what is wrong and what to do, as the widget does: "black friday deals! ·
     * Format → black-friday-deals", "(not set) · Missing value (Campaign medium)"; the email has no
     * columns for problem, field and suggestion. In HTML the value stands alone on the first line, to be found at a
     * glance, the rest in small below it, the suggestion dark and "no longer arriving" green with its check mark. A clean
     * spelling that is in use stands once, after the arrow. Whether the value still arrives only where it does not, as in
     * the findings table: almost every finding does. Matomo prints the label as HTML (it comes escaped from the API), so
     * the added texts are escaped. CSV and TSV keep the plain values, a missing one reads "(not set): Campaign medium".
     *
     * @param array<string, mixed> $processed
     * @param callable(string, array=): string $translate
     * @param int|null $valueLength the most characters of the value, null for all
     */
    private static function describe(array $processed, callable $translate, bool $forPeople, ?int $valueLength = null): void
    {
        $data = $processed['reportData'] ?? null;
        $metadata = $processed['reportMetadata'] ?? null;
        if (!$data instanceof DataTable || !$metadata instanceof DataTable) {
            return;
        }
        $escape = static function (string $text): string {
            return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        };
        // a PDF would print the tag
        $breakable = static function (string $escaped) use ($valueLength): string {
            return $valueLength === null ? self::breakable($escaped) : $escaped;
        };
        // Matomo builds the metadata table row by row with the data: the same position is the same finding
        $rows = array_values($data->getRows());
        foreach (array_values($metadata->getRows()) as $position => $row) {
            $type = (string) $row->getColumn('type');
            if (!isset($rows[$position]) || $type === '') {
                continue;
            }
            if (!$forPeople) {
                if ($type === Finding::INCOMPLETE) {
                    $rows[$position]->setColumn('label', self::labelled($translate('FeinwerkCampaignScore_EmptyValue'),
                        FindingTexts::field((string) $row->getColumn('field'), $translate), $translate));
                }
                continue;
            }
            // a possible typo in the row is named beside its value; a PDF shortens the values
            // and whether it still arrives, where the row's other values do not
            $typoState = $valueLength === null ? FindingTexts::typoState($row->getColumns(), $translate) : '';
            [$values, $isShorter] = FindingTexts::withoutClean((array) $row->getColumn('values'), (string) $row->getColumn('suggestion'));
            $named = $valueLength === null ? FindingTexts::valuesWithTypos($type, $values, $row->getColumn('typos'), $translate, $typoState) : '';
            if ($named === '' && $isShorter) {
                $named = implode(', ', array_keys($values));
            }
            $label = $type === Finding::INCOMPLETE
                ? $escape($translate('FeinwerkCampaignScore_EmptyValue'))
                : $breakable(self::shortened($named !== '' ? $named : (string) $rows[$position]->getColumn('label'), $valueLength, $escape));
            $typosToCheck = $typoState === '' ? FindingTexts::typosToCheck($row->getColumns(), $translate) : '';
            // the field only where it says something, as in the findings table
            $field = (string) $row->getColumn('field');
            $fieldName = FindingTexts::field($field, $translate);
            $problem = FindingTexts::type($type, $translate) . (FindingTexts::saysField($type, $field)
                ? ' (' . ($valueLength === null ? FindingTexts::breakableField($fieldName) : $fieldName) . ')' : '');
            $suggestion = html_entity_decode((string) $row->getColumn('suggestion'), ENT_QUOTES, 'UTF-8');
            $state = (string) $row->getColumn('arrival');
            $lastSeen = (string) $row->getColumn('last_seen');
            $arrival = $state === Arrival::ARRIVING ? '' : $escape(FindingTexts::arrival($type, $state, $lastSeen, $translate));
            $suggested = $breakable($escape($suggestion));
            if ($valueLength === null) {
                // the arrow stays with its suggestion
                $details = $escape($problem) . ($suggestion !== '' ? " →\u{00A0}<span style=\"" . self::SUGGESTION_STYLE . '">' . $suggested . '</span>' : '');
                $parts = [['html' => $details, 'isState' => false], ['html' => $arrival, 'isState' => Arrival::hasStopped($state)], ['html' => $escape($typosToCheck), 'isState' => false]];
                $rows[$position]->setColumn('label', '<span style="' . self::VALUE_STYLE . '">' . $label . '</span><br><span style="' . self::DETAILS_STYLE . '">'
                    . self::joined(array_values(array_filter($parts, static function (array $part): bool {
                        return $part['html'] !== '';
                    }))) . '</span>');
                continue;
            }
            // the characters themselves, not entities: the PDF report decodes only &amp;, &lt;, &gt; and quotes
            $details = $escape($problem) . ($suggestion !== '' ? ' → ' . $suggested : '');
            $states = ($arrival !== '' ? ' · ' . $arrival : '') . ($typosToCheck !== '' ? ' · ' . $escape($typosToCheck) : '');
            // in a PDF both states or none: "no longer arriving" alone would read as if the possible typo were gone, too
            $text = $label . ' · ' . $details;
            $whole = $text . $states;
            // as Matomo measures it: with the mark of a new finding, which markNew() puts before it, and an apostrophe as the
            // entity it still is then
            $printed = (int) $row->getColumn('new') === 1
                ? self::labelled($translate('FeinwerkCampaignScore_NewBadge'), $whole, $translate) : $whole;
            $rows[$position]->setColumn('label', mb_strlen($printed, 'UTF-8') > self::PDF_LABEL_LENGTH ? $text : $whole);
        }
    }

    /**
     * The section without one column: out of its names and of every row (Matomo prints every column of a row).
     *
     * @param array<string, mixed> $processed
     * @return array<string, mixed>
     */
    private static function withoutColumn(array $processed, string $column): array
    {
        unset($processed['columns'][$column]);
        $data = $processed['reportData'] ?? null;
        foreach ($data instanceof DataTable ? $data->getRows() : [] as $row) {
            $row->deleteColumn($column);
        }

        return $processed;
    }

    /**
     * A value as the API gives it (HTML-encoded), cut to $length characters with an ellipsis when longer: decoded before
     * the cut, so no entity is cut in half, and encoded again. Unchanged without a length or when it fits.
     *
     * @param callable(string): string $escape
     */
    private static function shortened(string $label, ?int $length, callable $escape): string
    {
        if ($length === null) {
            return $label;
        }
        $value = html_entity_decode($label, ENT_QUOTES, 'UTF-8');
        if (mb_strlen($value, 'UTF-8') <= $length) {
            return $label;
        }

        return $escape(rtrim(mb_substr($value, 0, $length - 1, 'UTF-8')) . '…');
    }

    /**
     * The points of the findings with one decimal, as in Matomo's report (the API has four); a small one keeps 0.1.
     *
     * @param array<string, mixed> $processed
     * @param (callable(int|float): string)|null $formatPoints with it the points read "+ 13.2" (HTML, PDF)
     */
    private static function roundPoints(array $processed, ?callable $formatPoints): void
    {
        $data = $processed['reportData'] ?? null;
        foreach ($data instanceof DataTable ? $data->getRows() : [] as $row) {
            $gain = $row->getColumn('score_gain');
            if (!is_numeric($gain)) {
                continue;
            }
            if ($gain > 0) {
                $points = max(FindingTexts::MIN_POINTS, round((float) $gain, 1));
                // a no-break space after the plus: Matomo formats a cell that is a number again and would drop it (the
                // PDF fonts of Latin, Greek and Cyrillic languages have this space)
                $row->setColumn('score_gain', $formatPoints !== null ? "+\u{00A0}" . $formatPoints($points) : $points);
            } elseif ($formatPoints !== null) {
                // no points: "-" as in the report's table
                $row->setColumn('score_gain', '-');
            }
        }
    }
}
