# ThinkOTB Diligence

AI-assisted due diligence for **companies, individuals and websites**. Each case gets a **Trust Score from 0 to 100%**, a category breakdown, red flags, recommendations, sources and a branded report, with a full audit trail.

Live target: `https://diligence.thinkotb.eu` (SiteGround shared hosting).

## What it does

| Area | Features |
|---|---|
| Screening | Company, individual and website cases. AI web research with cited sources (Claude + web search). Structured AI scoring across five categories. |
| Automated checks | Domain age (RDAP), DNS, SSL/TLS certificate, website security headers, SPF/DMARC email spoofing protection. Sanctions and PEP screening via OpenSanctions (optional key). |
| Third-party risk | Case register with filters, risk bands, due diligence levels, scheduled re-screening (monthly, quarterly, yearly), alerts when a score drops or a critical flag appears. |
| Governance | Document vault per case, analyst notes, approve / escalate / reject decisions with rationale, printable PDF report, audit log of every view, upload and decision, user roles (admin, analyst, viewer). |
| Privacy | Lawful basis recorded for every individual, retention date per case. |

### How the score works

Five categories, each 0 to 100, weighted by subject type:

| Category | Company | Individual | Website |
|---|---|---|---|
| Identity & registration | 20% | 25% | 15% |
| Legal & sanctions | 30% | 40% | 15% |
| Financial health | 20% | 5% | 0% |
| Reputation & adverse media | 15% | 30% | 25% |
| Cyber & digital footprint | 15% | 0% | 45% |

Where both AI and automated checks score a category, the result is 60% AI and 40% checks, and the AI can't lift a category more than 30 points above weak hard evidence. Missing evidence counts as 50, so "nothing found" is never rewarded. Caps: sanctions match 20%, any critical red flag 25%, domain under 30 days 45%, two or more high flags 55%, PEP 65%.

Bands: 80–100% low risk, 60–79% moderate, 40–59% elevated, under 40% high.

## Stack

PHP 8.1+ and MySQL, plain HTML/CSS/JS, no build step. It runs on SiteGround shared hosting as uploaded files. AI calls use the official Anthropic PHP SDK (`anthropic-ai/sdk`) with model `claude-opus-5-5`, server-side web search, structured outputs and the server-side refusal fallback.

```
index.php        front controller (all pages)
install.php      one-time installer (delete after use)
cron.php         scheduled re-screening (CLI only)
app/             code, views, config (blocked from the web)
app/services/    WebsiteChecks, Sanctions, AiAnalyst, Scoring, Screening
assets/          CSS, JS, icon
storage/         uploads and logs (blocked from the web)
vendor/          Composer libraries (in the release zip)
```

## Deploy to SiteGround

**Updates deploy automatically.** After the first install below, every merge into `main` is tested and copied to the live site by GitHub Actions. One-time setup: [docs/DEPLOY.md](docs/DEPLOY.md).

First install:

1. **Subdomain.** Site Tools > Domain > Subdomains: create `diligence.thinkotb.eu`. Its folder is `www/diligence.thinkotb.eu/public_html`.
2. **SSL.** Site Tools > Security > SSL Manager: install Let's Encrypt for the subdomain, then turn on HTTPS Enforce.
3. **PHP version.** Site Tools > Devs > PHP Manager: set 8.2 or newer for the subdomain.
4. **Database.** Site Tools > Site > MySQL: create a database and a user with all privileges on it. Note the name, user and password.
5. **Upload.** Download `thinkotb-diligence.zip` (from the GitHub Actions "Build deploy package" run, or the zip shared in the project). In Site Tools > Site > File Manager, open `public_html` for the subdomain, upload the zip and extract it there.
6. **Install.** Visit `https://diligence.thinkotb.eu/install.php`, enter the database details, the first admin account and the API keys. Then **delete `install.php`**.
7. **Cron.** Site Tools > Devs > Cron Jobs, every hour:
   `php /home/customer/www/diligence.thinkotb.eu/public_html/cron.php`
   (copy the exact path from the app's Setup status page).
8. **Optional hardening.** Move `app/config.php` one level above `public_html` and rename it `diligence-config.php`. The app looks there first.

### API keys

- **Anthropic** (required for AI research and scoring): console.anthropic.com. Web research and a first triage pass run on `anthropic.research_model` (default Claude Sonnet 5.5); the final scoring runs on `anthropic.model` (default Claude Opus 5.5). Each screening logs its AI usage and estimated cost to the live log and `storage/logs/app.log`.
- **UK Companies House** (free, recommended): developer.company-information.service.gov.uk. Paste it on the Setup status page. Screenings of people then look up their UK directorships, ownership (persons with significant control) and disqualifications directly; UK companies get their officers and owners.
- **OpenSanctions** (optional): opensanctions.org/api. Free for non-commercial use; client work needs a commercial licence.

Keys live in the config file on the server. Never commit them.

## Local development

```bash
composer install
php -S 127.0.0.1:8080
# open http://127.0.0.1:8080/install.php and choose SQLite
php tests/scoring_test.php
```

`tests/mock_anthropic.php` is a stand-in for the Messages API. Set `'base_url' => 'http://127.0.0.1:8090'` under `anthropic` in the config and run `php -S 127.0.0.1:8090 tests/mock_anthropic.php` to test the AI flow without a key.

## Limitations

The Trust Score is an evidence-based risk assessment of public information at the screening date. It is not a legal opinion, credit rating or guarantee. Maltese company registry data has no public API, so registry extracts are uploaded as documents for now.

## Screening depth

Every screening works through an explicit due diligence checklist for the subject type:
- Companies have 16 checks, including registry, directors, beneficial owners, sanctions, PEP, litigation, insolvency, licences, financials, VAT, adverse media, reviews, country risk and website.
- Individuals have 12 checks.
- Websites have 8 checks.

Each check is reported as clear, concern, adverse, no information or not checked, with sources.

How a company screening runs:
1. Automated look-ups: sanctions and PEP (OpenSanctions), LEI record (GLEIF, no key needed), registry record and current directors (OpenCorporates, optional token), and VAT validity on EU VIES (no key needed) when a VAT number is in the case.
2. Four research lanes, each its own AI call: registry, people and ownership; sanctions, courts and regulators; financial standing, insolvency and tax; media, reputation and digital footprint. Every checklist item comes with minimum searches (for example the Malta courts, MFSA and MGA registers, the Government Gazette and the Maltese press), and the researcher must say what it searched and which sources were blocked.
3. Verification: VAT found by research is checked on VIES, the official website gets the technical checks, and every director and owner found is screened against sanctions and PEP lists.
4. Scoring, then a second, deeper pass on every item still marked "no information" or "not checked", four items at a time, then re-scoring.

Only sources the memo actually cites or opened are kept on the report.

Research budget is set per checklist item, by due diligence level:

| Level | Searches per item | Page fetches per item |
|---|---|---|
| Standard | 3 | 1.5 |
| Enhanced | 4 | 2 |
| Critical | 5 | 2.5 |

`anthropic.profile` scales this: `fast` (x0.75), `balanced` (default) or `thorough` (x1.5).

`anthropic.fast_mode => true` turns on Claude fast mode, which gives quicker output at premium prices.

If no website is supplied, the researcher identifies the official site and the technical website checks run on it.

Some sources cannot be automated: the Malta Business Registry company documents and the register of beneficial owners need a paid or authorised account, filed accounts are paid documents, and some court and gazette sites block automated access. The report names these so they can be checked by hand.

Each screening writes its stage timings to `storage/logs/app.log`.

## Completion alerts

- **In the browser.** When a screening finishes, the page plays a short chime and shows a desktop notification. Click "Turn on completion alerts" on the scanner once to allow them.
- **By email.** A summary is emailed to the case owner and to any addresses in `notify.emails`. It includes the score, risk band, checklist coverage, red flags and a link to the case.
- **Sending.** Set `notify.smtp` to send through a mailbox on your domain. On SiteGround use host `mail.<domain>`, port 465 with `ssl`, and the mailbox login. Without SMTP the app falls back to PHP `mail()`.
- **Testing.** Admins can check delivery under System status > Send me a test email.
