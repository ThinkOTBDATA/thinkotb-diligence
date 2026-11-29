# Automatic deploys to SiteGround

Once this is set up, every change merged into `main` on GitHub is tested and copied to `https://diligence.thinkotb.eu` within a couple of minutes. You no longer upload zips in File Manager.

The workflow is `.github/workflows/deploy.yml` ("Deploy to SiteGround" on the Actions tab).

## What it does on each merge

1. Checks the PHP files for syntax errors and runs the scoring tests. If anything fails, nothing is deployed.
2. Installs the Composer libraries (`vendor/`).
3. Logs in to SiteGround over SSH and copies only the files that changed into `www/diligence.thinkotb.eu/public_html`.
4. Checks that the live site still answers.

It never touches the files that belong only to the server:

- `app/config.php` (and `diligence-config.php`), which hold your database password and API keys
- `storage/` (uploaded documents, logs, the install lock)
- `install.php` (so it doesn't come back after you deleted it)

It never deletes anything on the server. If a file is removed from the code, delete it in File Manager if you want it gone.

## One-time setup (about 10 minutes)

### Step 1. Create an SSH key in SiteGround

1. Open **Site Tools** for thinkotb.eu.
2. Go to **Devs > SSH Keys Manager**.
3. On the **Create** tab, enter:
   - Key name: `github-deploy`
   - Key password: make up a strong password and keep it for Step 3
4. Click **Create**.

### Step 2. Copy three things from SiteGround

Still in **SSH Keys Manager**, find `github-deploy` in the **Manage SSH Keys** list and open its menu (the three dots on the right).

1. Choose **Private Key**. Copy the whole text, including the `-----BEGIN ...` and `-----END ...` lines.
2. Choose **SSH Credentials**. Note the **Hostname** (for example `ssh.thinkotb.eu` or `gukm1234.siteground.biz`), the **Username** (for example `u1234-abcd5678`) and the **Port** (normally `18765`).

### Step 3. Add the secrets to GitHub

Open https://github.com/ThinkOTBDATA/thinkotb-diligence/settings/secrets/actions and click **New repository secret** once for each row:

| Name | Value |
|---|---|
| `SITEGROUND_HOST` | the Hostname from Step 2 |
| `SITEGROUND_USER` | the Username from Step 2 |
| `SITEGROUND_SSH_KEY` | the whole Private Key text from Step 2 |
| `SITEGROUND_SSH_PASSPHRASE` | the key password you chose in Step 1 |
| `SITEGROUND_PORT` | only if the port is not `18765` |

GitHub keeps secrets encrypted. Nobody can read them back, including from the workflow logs.

### Step 4. Run the first deploy

1. Open https://github.com/ThinkOTBDATA/thinkotb-diligence/actions/workflows/deploy.yml
2. Click **Run workflow**, keep branch `main`, then click the green **Run workflow** button.
3. Wait for the green tick (1 to 2 minutes). Open the run to see the list of files it uploaded.

From then on it runs by itself after every merge into `main`.

## If something goes wrong

| Message in the run | What to do |
|---|---|
| "Deploy skipped. Missing GitHub secrets" | One of the secrets in Step 3 is missing or misspelled. |
| "Could not log in to SiteGround over SSH" | Check the host, username and port. Make sure the key was copied in full and the password is right. |
| "Logged in, but the folder ... was not found" | The site folder is different. Add a repository **variable** (same page, Variables tab) named `SITEGROUND_PATH` with the folder path from your home folder, for example `www/diligence.thinkotb.eu/public_html`. |
| "The live site returned HTTP 500" | The files are uploaded but the site errors. Check `storage/logs/app.log` and the PHP error log in Site Tools, or revert the merge on GitHub (which deploys the previous version). |

To roll back, revert the pull request on GitHub. The revert is a merge into `main`, so it deploys the earlier code.

To switch off automatic deploys, go to Actions > Deploy to SiteGround > the "..." menu > **Disable workflow**.

## Database changes

The deploy copies code only. If a future release needs a database change, the app or its release notes will say so.
