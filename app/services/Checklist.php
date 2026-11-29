<?php
declare(strict_types=1);

/**
 * The explicit due diligence checklist per subject type. Every item is researched and
 * reported back with a status, so a screening can never silently skip a check.
 *
 * Statuses: clear (checked, nothing adverse), concern (some issue or doubt),
 * adverse (serious negative finding), not_found (searched, no information available),
 * not_checked (could not be researched in this run).
 */
final class Checklist
{
    public const STATUSES = ['clear', 'concern', 'adverse', 'not_found', 'not_checked'];

    /** key => [label, category, what to look for] */
    private const ITEMS = [
        'company' => [
            'registry' => ['Company registry record', 'identity', 'Find the entry in the official business registry of the country of registration (for Malta, the Malta Business Registry; otherwise the national registry or OpenCorporates). Confirm exact legal name, registration number, incorporation date, legal form and current status (active, struck off, in liquidation).'],
            'address' => ['Registered address and presence', 'identity', 'Check the registered office and trading address. Flag virtual offices, mass-registration addresses or addresses shared with many unrelated companies.'],
            'directors' => ['Directors and officers', 'identity', 'Identify current directors, company secretary and legal representatives. Note recent changes and any director linked to failed, struck-off or sanctioned companies.'],
            'ubo' => ['Shareholders and beneficial owners', 'legal', 'Identify shareholders and ultimate beneficial owners (25%+). Note nominee arrangements, trusts, or ownership through offshore or high-risk jurisdictions.'],
            'group' => ['Group structure and related entities', 'identity', 'Identify parent companies, subsidiaries and closely related entities, and whether any of them carry adverse findings.'],
            'sanctions' => ['Sanctions (company, owners, directors)', 'legal', 'Check the company, its owners and directors against EU, UN, UK (OFSI) and US (OFAC) sanctions lists and sanctions-related news.'],
            'pep' => ['Politically exposed persons', 'legal', 'Check whether owners or directors are politically exposed persons or close associates of one.'],
            'litigation' => ['Litigation and court records', 'legal', 'Search court judgments, lawsuits, arbitration and enforcement proceedings involving the company (for Malta, the courts of Malta judgments database).'],
            'insolvency' => ['Insolvency and liquidation', 'financial', 'Search for liquidation, bankruptcy, administration, receivership or winding-up notices, including in official gazettes.'],
            'regulatory' => ['Licences and regulatory warnings', 'legal', 'If the business is regulated (financial services, gaming, crypto, health, etc.), confirm its licence on the regulator register (for Malta, MFSA or MGA). Search regulator warning lists, fines and enforcement actions.'],
            'financials' => ['Financial statements and stability', 'financial', 'Find filed accounts, revenue or size indicators, funding, credit or payment-behaviour signals, and any going-concern doubts.'],
            'tax' => ['VAT and tax registration', 'identity', 'Check for a valid EU VAT number (VIES) or local tax registration where applicable, and any reported tax disputes.'],
            'adverse_media' => ['Adverse media', 'reputation', 'Search news for fraud, corruption, bribery, money laundering, tax evasion, environmental or labour abuses, and other negative coverage of the company and its key people.'],
            'reviews' => ['Customer and supplier reputation', 'reputation', 'Check reviews and complaints (Trustpilot, Google, forums, consumer bodies) for patterns of non-delivery, non-payment or scams.'],
            'jurisdiction' => ['Jurisdiction and country risk', 'legal', 'Assess the risk of the countries involved: FATF grey or black lists, EU high-risk third countries, sanctioned jurisdictions, tax havens.'],
            'digital' => ['Website and digital footprint', 'cyber', 'Confirm the website belongs to this company, details on it match the registry, and the company has a plausible digital footprint for its claimed size and age.'],
        ],
        'individual' => [
            'identity' => ['Identity and public profile', 'identity', 'Confirm the person exists and matches the details given (name, nationality, age, location) through professional profiles, official sources and press. Be strict about namesakes.'],
            'roles' => ['Current and past roles', 'identity', 'Verify the stated role or occupation and the career history.'],
            'directorships' => ['Directorships and business interests', 'identity', 'Find companies where the person is or was a director, shareholder or beneficial owner, including struck-off or failed companies.'],
            'sanctions' => ['Sanctions', 'legal', 'Check EU, UN, UK (OFSI) and US (OFAC) sanctions lists and sanctions-related news.'],
            'pep' => ['Politically exposed person status', 'legal', 'Check for current or past public office, senior roles in state-owned entities or political parties, and close family or associates of PEPs.'],
            'criminal' => ['Criminal and court records', 'legal', 'Search for criminal charges, convictions, civil judgments and court cases reported in public sources.'],
            'insolvency' => ['Personal insolvency', 'financial', 'Search for personal bankruptcy or insolvency notices, including in official gazettes.'],
            'disqualification' => ['Director disqualifications and regulatory bans', 'legal', 'Search director disqualification registers and regulator actions, bans or warnings naming the person.'],
            'adverse_media' => ['Adverse media', 'reputation', 'Search news for fraud, corruption, money laundering, violence, harassment and other negative coverage.'],
            'associations' => ['Associations and connected parties', 'reputation', 'Identify close business associates or connected companies with adverse findings.'],
            'jurisdiction' => ['Jurisdiction and country risk', 'legal', 'Assess the risk of countries of nationality, residence and business: FATF lists, EU high-risk third countries, sanctioned jurisdictions.'],
            'digital' => ['Digital footprint consistency', 'cyber', 'Check that the person\'s online presence is consistent with the claimed identity and history, and flag signs of fabricated profiles.'],
        ],
        'website' => [
            'operator' => ['Operator identity', 'identity', 'Identify who runs the site (imprint, terms, privacy policy, registry). Check the operator exists and matches the details on the site.'],
            'contact' => ['Contact details and legal pages', 'identity', 'Check for a physical address, phone, company number, terms, privacy policy and refund policy, and whether they are genuine rather than copied.'],
            'scam_reports' => ['Scam and fraud reports', 'reputation', 'Search scam databases, forums and news for fraud, phishing, fake shop or non-delivery reports about the domain.'],
            'blacklists' => ['Phishing and malware blacklists', 'cyber', 'Search for listings on Google Safe Browsing, PhishTank, URLhaus and similar blocklists or security vendor reports.'],
            'regulatory' => ['Regulator warnings', 'legal', 'Search regulator warning lists (for example MFSA, FCA, ESMA, MGA, consumer authorities) for the domain or operator.'],
            'reviews' => ['Customer reviews', 'reputation', 'Check Trustpilot and other reviews for patterns of complaints, and watch for fake-looking review profiles.'],
            'content' => ['Content authenticity', 'reputation', 'Check for cloned content, fake trust badges, implausible discounts or claims, and mismatches between the site and its claimed business.'],
            'history' => ['Domain history and ownership changes', 'cyber', 'Look for evidence of recent ownership changes, previous use of the domain, or a sudden change in what the site sells.'],
        ],
    ];

    /** @return array<string,array{label:string,category:string,guidance:string}> */
    public static function items(string $type): array
    {
        $out = [];
        foreach (self::ITEMS[$type] ?? self::ITEMS['company'] as $k => [$label, $cat, $guide]) {
            $out[$k] = ['label' => $label, 'category' => $cat, 'guidance' => $guide];
        }
        return $out;
    }

    /**
     * Split the checklist into two research lanes so each AI call stays short:
     * lane a = identity and legal items, lane b = financial, reputation and cyber items.
     */
    public static function lane(string $type, string $lane): array
    {
        $keys = [];
        foreach (self::items($type) as $k => $it) {
            $inA = in_array($it['category'], ['identity', 'legal'], true);
            if (($lane === 'a') === $inA) {
                $keys[] = $k;
            }
        }
        return $keys;
    }

    public static function promptList(string $type, ?array $only = null): string
    {
        $lines = [];
        foreach (self::items($type) as $k => $it) {
            if ($only !== null && !in_array($k, $only, true)) {
                continue;
            }
            $lines[] = "- [$k] {$it['label']}: {$it['guidance']}";
        }
        return implode("\n", $lines);
    }

    /** Merge AI results onto the checklist, so every item is present in order. */
    public static function normalize(string $type, array $results): array
    {
        $byKey = [];
        foreach ($results as $r) {
            if (isset($r['key'])) {
                $byKey[$r['key']] = $r;
            }
        }
        $out = [];
        foreach (self::items($type) as $k => $it) {
            $r = $byKey[$k] ?? [];
            $status = in_array($r['status'] ?? '', self::STATUSES, true) ? $r['status'] : 'not_checked';
            $out[] = [
                'key' => $k,
                'label' => $it['label'],
                'category' => $it['category'],
                'status' => $status,
                'finding' => (string) ($r['finding'] ?? 'Not covered in this screening.'),
                'sources' => array_values(array_filter((array) ($r['sources'] ?? []), 'is_string')),
            ];
        }
        return $out;
    }

    /** @return array{done:int,total:int,clear:int,concern:int,adverse:int,not_found:int,not_checked:int} */
    public static function coverage(array $list): array
    {
        $c = array_fill_keys(self::STATUSES, 0);
        foreach ($list as $i) {
            $c[$i['status']] = ($c[$i['status']] ?? 0) + 1;
        }
        return $c + ['total' => count($list), 'done' => count($list) - $c['not_checked']];
    }

    public static function statusLabel(string $s): string
    {
        return ['clear' => 'Clear', 'concern' => 'Concern', 'adverse' => 'Adverse', 'not_found' => 'No information', 'not_checked' => 'Not checked'][$s] ?? $s;
    }
}
