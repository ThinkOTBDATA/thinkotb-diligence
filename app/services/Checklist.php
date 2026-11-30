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
            'directorships' => ['Directorships and business interests', 'identity', 'Find companies where the person is or was a director, shareholder, associate or beneficial owner, in every country they are linked to (not only where they live), including struck-off or failed companies. Trace each company, brand or website linked to the person to its registry entry and record their role.'],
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
     * Research lanes: each lane is one AI research call (one request on the server),
     * small enough to finish inside the host's time limit with a full search budget.
     */
    public const LANES = [
        'company' => [
            'a' => ['Registry, people and ownership', ['registry', 'address', 'directors', 'ubo', 'group']],
            'b' => ['Sanctions, courts and regulators', ['sanctions', 'pep', 'litigation', 'regulatory', 'jurisdiction']],
            'c' => ['Financial standing, insolvency and tax', ['insolvency', 'financials', 'tax']],
            'd' => ['Media, reputation and digital footprint', ['adverse_media', 'reviews', 'digital']],
        ],
        'individual' => [
            'a' => ['Identity, roles and business interests', ['identity', 'roles', 'directorships']],
            'b' => ['Sanctions, PEP, courts and bans', ['sanctions', 'pep', 'criminal', 'disqualification']],
            'c' => ['Insolvency, associates and country risk', ['insolvency', 'associations', 'jurisdiction']],
            'd' => ['Media and digital footprint', ['adverse_media', 'digital']],
        ],
        'website' => [
            'a' => ['Operator, legal pages and domain history', ['operator', 'contact', 'history']],
            'b' => ['Blacklists and regulator warnings', ['blacklists', 'regulatory']],
            'c' => ['Scam reports and reviews', ['scam_reports', 'reviews']],
            'd' => ['Content authenticity', ['content']],
        ],
    ];

    /**
     * Searches the researcher must run for an item, at minimum. {name} is the subject's name.
     * Primary sources first; these are what an analyst would check by hand.
     */
    private const SEARCHES = [
        'registry' => ['"{name}" site:opencorporates.com', '"{name}" company registration number', '"{name}" Malta Business Registry C (for Maltese companies)'],
        'address' => ['the registered address in quotes, to see how many companies share it', '"{name}" registered office'],
        'directors' => ['"{name}" director', '"{name}" managing director OR CEO OR founder', '"{name}" site:linkedin.com'],
        'ubo' => ['"{name}" shareholder OR owner OR "beneficial owner"', '"{name}" owned by OR subsidiary of'],
        'group' => ['"{name}" group OR parent company OR subsidiary'],
        'sanctions' => ['"{name}" sanctions', 'each director and owner found + sanctions'],
        'pep' => ['each director and owner found + minister OR politician OR "public official"'],
        'litigation' => ['"{name}" site:ecourts.gov.mt (Malta)', '"{name}" court OR lawsuit OR judgment OR tribunal', '"{name}" il-qorti (Maltese press)'],
        'insolvency' => ['"{name}" liquidation OR winding up OR insolvency OR bankruptcy', '"{name}" Government Gazette (Malta: gov.mt gazette)', '"{name}" struck off OR dissolved'],
        'regulatory' => ['"{name}" site:mfsa.mt', '"{name}" site:mga.org.mt', '"{name}" regulator warning OR fine OR enforcement', '"{name}" licence OR licensed'],
        'financials' => ['"{name}" revenue OR turnover OR employees', '"{name}" annual report OR financial statements OR accounts', '"{name}" funding OR investment OR credit rating'],
        'tax' => ['"{name}" VAT number OR "VAT No" OR "MT" VAT', '"{name}" tax dispute OR tax evasion'],
        'adverse_media' => ['"{name}" fraud OR scam OR investigation', '"{name}" corruption OR bribery OR "money laundering"', '"{name}" complaint OR dispute OR controversy', 'each director found + fraud OR court OR investigation', '"{name}" site:timesofmalta.com OR site:maltatoday.com.mt OR site:theshiftnews.com OR site:newsbook.com.mt'],
        'reviews' => ['"{name}" reviews', '"{name}" site:trustpilot.com', '"{name}" complaints OR "not paid" OR "never delivered"'],
        'jurisdiction' => ['FATF grey list current (country of registration and owners)'],
        'digital' => ['"{name}" official website', 'the website domain + "{name}"'],
        'identity' => ['"{name}"', '"{name}" site:linkedin.com', '"{name}" + country or role given'],
        'roles' => ['"{name}" + stated role or company'],
        'directorships' => ['"{name}" director site:opencorporates.com', '"{name}" director OR shareholder OR founder', 'the name in reverse order (SURNAME Given) + director OR shareholder OR asociat OR administrator', 'each company, brand or website linked to the person + its registry entry in its own country'],
        'criminal' => ['"{name}" court OR charged OR convicted OR arraigned', '"{name}" site:ecourts.gov.mt (Malta)'],
        'disqualification' => ['"{name}" disqualified director OR banned OR regulator warning'],
        'associations' => ['"{name}" business partner OR associate OR co-founder'],
        'operator' => ['the domain + company OR owner OR operator', 'the domain imprint OR "terms and conditions"'],
        'contact' => ['fetch the site\'s contact, terms and privacy pages'],
        'scam_reports' => ['the domain + scam OR fraud OR fake', 'the domain site:scamadviser.com OR site:trustpilot.com'],
        'blacklists' => ['the domain + phishing OR malware OR blacklist'],
        'history' => ['the domain + "previously" OR "formerly" OR "new owner"', 'web.archive.org for the domain'],
        'content' => ['a distinctive sentence from the site in quotes, to find cloned copies'],
    ];

    /** @return string[] checklist keys of a research lane */
    public static function lane(string $type, string $lane): array
    {
        return self::LANES[$type][$lane][1] ?? self::LANES['company'][$lane][1] ?? [];
    }

    public static function laneLabel(string $type, string $lane): string
    {
        return self::LANES[$type][$lane][0] ?? self::LANES['company'][$lane][0] ?? 'Research';
    }

    /** Checklist lines for a prompt; with $name, each item lists the searches it needs at minimum. */
    public static function promptList(string $type, ?array $only = null, ?string $name = null): string
    {
        $lines = [];
        foreach (self::items($type) as $k => $it) {
            if ($only !== null && !in_array($k, $only, true)) {
                continue;
            }
            $line = "- [$k] {$it['label']}: {$it['guidance']}";
            if ($name !== null && !empty(self::SEARCHES[$k])) {
                $q = array_map(fn($x) => str_replace('{name}', $name, $x), self::SEARCHES[$k]);
                $line .= "\n  Minimum searches: " . implode(' | ', $q);
            }
            $lines[] = $line;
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
