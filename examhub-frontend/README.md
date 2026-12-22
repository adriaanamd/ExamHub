
  # ExamHub Frontend

  Frontend application for the online examination system.

  ## Running the code

  Run `npm i` to install the dependencies.

  Run `npm run dev` to start the development server.

  ## Vercel

  Deploy this folder as the Vercel project root. The project includes `vercel.json` with the Vite build command, `dist/client` output directory, and SPA route rewrite.

  Set `VITE_PHP_BASE_URL` in Vercel to the hosted backend API gateway URL.

  ## Netlify

  Deploy either from the repository root (using `/netlify.toml`) or with `examhub-frontend` as the Base directory (using `examhub-frontend/netlify.toml`). Both configure `npm ci && npm run build`, publish `dist/client`, Node `22.23.4`, and SPA fallback (`/* -> /_shell.html` with status `200`, also mirrored in `public/_redirects`).

  Set `VITE_PHP_BASE_URL` in Netlify site environment variables to your IBM Cloud Code Engine gateway URL (for example `https://<gateway-app>.<region>.codeengine.appdomain.cloud/api`), or deploy via CLI from `examhub-frontend/`:

  ```bash
  npm ci && npm run build
  netlify deploy --prod --dir=dist/client
  ```
  
