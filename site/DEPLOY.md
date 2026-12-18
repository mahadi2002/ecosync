# Deploying the showcase site (SCRUM-70)

Prepared 2026-12-18. **G3 approved by Mahadi on 2026-12-18 (Cloudflare Pages).** Steps 1-6 are the owner's, in his Cloudflare and GitHub accounts; step 7 and 8 wait for G4. Workflow: `.github/workflows/site.yml`.

## How it works
- Every pull request that touches the site builds it, runs the smoke and demo tests, and keeps `site/dist` as a downloadable artifact. No secrets, no deploy.
- A push to `main` builds, tests and uploads `site/dist` to the **preview** (`https://preview.<project>.pages.dev`). Production changes only from a manual run on `main` with target **production**, so nothing goes live without that run (G4). If the `production` environment offers Required reviewers, it also waits for your approval; on a free private repo GitHub does not offer them.
- The workflow uses `wrangler@4.176.0` through `npx`, so no third-party deploy Action is trusted with the token.

## One-time setup
1. **Cloudflare Pages project: nothing to do.** The deploy job creates it on its first run (`wrangler pages project create`, production branch `main`), with the name in `CLOUDFLARE_PAGES_PROJECT` (for example `ecosync-site`). Do not use **Create application** in the dashboard: it now makes a Git-connected Worker, which builds every push and fails. If one was made by mistake, delete it (Workers & Pages, the project, Settings, Delete).
2. **API token.** My Profile, API Tokens, Create Token, custom token. One permission only: **Account, Cloudflare Pages, Edit**, limited to your account. No zone or DNS permissions. Copy the token once.
3. **Account ID.** Shown on the right of the Workers & Pages overview page.
4. **GitHub secrets and variable** (repo Settings, Secrets and variables, Actions):
   - secret `CLOUDFLARE_API_TOKEN` = the token
   - secret `CLOUDFLARE_ACCOUNT_ID` = the account ID
   - variable (not a secret) `CLOUDFLARE_PAGES_PROJECT` = the Pages project name, for example `ecosync-site` (lowercase letters, digits and `-`)
   Put the secrets in the `production` environment (step 5) rather than repo-wide, so only the approved deploy job can read them.
5. **`production` environment.** Settings, Environments, New environment `production`. Tick **Required reviewers** and add yourself. Under deployment branches choose **Selected branches: main**.
6. **Preview deploy (before G4).** Actions, Site, Run workflow on `main`, target **preview**, approve the `production` review. Wrangler prints a preview URL (`https://preview.<project>.pages.dev`). Open it and click through every page and the demo; this is the G4 smoke test. Nothing is on the custom domain yet.
7. **G4, then production.** After the G4 yes: Run workflow on `main` with target **production**. A merge to `main` alone only updates the preview.
8. **Custom domain (after G4 only).** Pages project, Custom domains, Set up a domain, `ecosync.mahadihasantanmay.com`. If the zone `mahadihasantanmay.com` is on the same Cloudflare account, Cloudflare adds the DNS record. Otherwise add it in DNS: type **CNAME**, name `ecosync`, target `<project>.pages.dev`, proxied. Wait for the certificate to turn Active, then open the live URL and click through every page.

## Rollback
- Fastest: Cloudflare dashboard, the Pages project, Deployments, pick an older one, **Rollback to this deployment**.
- Command line: `npx wrangler@4.176.0 pages deployment list --project-name=<project>` lists deployments (needs `CLOUDFLARE_API_TOKEN` and `CLOUDFLARE_ACCOUNT_ID` in the shell). Promote an old one with the dashboard rollback above; check `npx wrangler@4.176.0 pages deployment --help` for a rollback subcommand.
- Always works: revert the bad commit on `main`; the push rebuilds and, after your approval, deploys the reverted site. Or re-run an older successful run of the Site workflow, which redeploys that run's artifact only while the artifact is still kept (14 days).
- Triggers: a page is blank or 404, the demo logs console errors, or a file outside the allowlist is served.

## Free-tier limits that matter
**UNVERIFIED.** The current Cloudflare documentation could not be reached from the build session (developers.cloudflare.com was blocked), so these figures are from memory and must be re-checked at https://developers.cloudflare.com/pages/platform/limits/ before G3 (record the date you checked):
- Pages Free: about 500 Git-integration builds per month (does not apply: we build in GitHub Actions and use Direct Upload).
- Up to 20,000 files per deployment and 25 MiB per file (the site is a few hundred files, diagrams about 1.3 MB each).
- Up to 100 custom domains per project; static asset requests and bandwidth are not metered on the free plan.
- GitHub Actions on a private repo: 2,000 free minutes per month (https://docs.github.com/en/billing, also to re-check).
- `_headers` is supported by Pages (this removes the Workers `_headers` open question in ARCHITECTURE.md).

## Secrets handling
Secrets are read only by the `deploy` job, which runs only on `main`. The token is passed as an environment variable and never echoed. Pull request jobs never see it, and the workflow never uses `pull_request_target`. If the token leaks, delete it in Cloudflare and create a new one (step 2, then update the GitHub secret).
