# Fyntix — Vercel Drop ZIP

This is the updated Fyntix website packaged as a Vite project for Vercel Drop. It includes the Fanshawe Driving School case study, updated Work page, cookie buttons labeled “Allow Cookies” and “Don't Allow”, original Stories carousel, all existing pages and bundled assets.

## Deploy this ZIP

1. Sign in to Vercel and open https://vercel.com/drop.
2. Drag `Fyntix-Vercel-Drop.zip` directly onto the page, or choose it from your files. You do not need to unzip it first.
3. Select your team and enter a project name.
4. Select **Deploy**. Vercel installs dependencies, builds the project and returns your live URL.

The archive contains the source project. Vercel performs the build; no Git repository or local build is required. This package has not been deployed to a Vercel account by its preparation alone. Each new drop at vercel.com/drop creates a new project.

## Included deployment configuration

`vercel.json` provides these settings:

| Setting | Value |
| --- | --- |
| Framework | Vite |
| Node.js | 24.x, selected by package.json |
| Install command | npm ci |
| Build command | npm run build |
| Output directory | dist |
| Page URLs | Clean URLs with trailing slashes |

The build generates page-specific HTML for every route, including nested Work case studies and blog articles. CSS, scripts, images and fonts are bundled. Generated output, installed dependencies, Git history and ChatGPT Site identity are excluded from the ZIP.

## Automatic Site URL

The npm prebuild step runs `scripts/configure-origin.mjs --auto`. It chooses the first available value from:

1. SITE_URL
2. VERCEL_PROJECT_PRODUCTION_URL
3. VITE_VERCEL_PROJECT_PRODUCTION_URL
4. VERCEL_URL
5. VITE_VERCEL_URL

The Vercel production domain is used for canonical URLs, the sitemap, metadata and absolute content links. No URL from the original ChatGPT account is retained. The source ZIP uses the neutral placeholder `https://fyntix.example`, which the deployment build replaces.

For a custom domain, attach it to the Vercel project, optionally set SITE_URL to the full HTTPS domain, then redeploy. If system variables are disabled in your project, enable them in Environment Variables or provide SITE_URL before rebuilding.

## Local verification (optional)

```sh
npm ci
node scripts/configure-origin.mjs https://YOUR-PRODUCTION-DOMAIN
npm run build
node --test scripts/privacy-metadata.test.mjs scripts/fanshawe-case-study.test.mjs
```

All 12 project checks were verified during packaging. The Fanshawe reporting uses the reconciled monthly data included in `content/work/fanshawe-driving-school.json`.

## Existing website behavior

Optional Vimeo videos need an internet connection and visitor consent. Enquiry and application forms remain without a submission backend; the contact address is info@fyntix.com. Hosting the site on Vercel does not add a form backend.

## Official documentation

- Vercel Drop: https://vercel.com/docs/drop
- Vite: https://vercel.com/docs/frameworks/frontend/vite
- Project configuration: https://vercel.com/docs/project-configuration/vercel-json
- System environment variables: https://vercel.com/docs/environment-variables/system-environment-variables
