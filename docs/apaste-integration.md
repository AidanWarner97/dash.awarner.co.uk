# aPaste integration

The aPaste project page calls the aPaste server's management API from PHP over
HTTPS. It provides status, paste browsing and deletion, branding, and upload
limits. The dashboard does not connect to aPaste's MariaDB server.

The aPaste project has an overview, a Pastes page for browsing and deletion,
and a Settings page. Project identity is saved separately from the site's
branding and upload limits. The dashboard project domain is used for public
links; the API URL is configured independently.

1. Generate a unique token on a trusted machine with `openssl rand -hex 32`.
2. Set `APASTE_API_TOKEN` to that token in aPaste's protected server
   environment and restart aPaste.
3. Set `APASTE_API_URL=https://paste.awarner.co.uk` and the same
   `APASTE_API_TOKEN` in the dashboard's protected `.env` or process
   environment. The URL must be an HTTPS origin with a valid certificate.
4. Ensure the dashboard server can reach the aPaste HTTPS reverse proxy. No
   MariaDB connection between servers is required. If possible, restrict
   `/api/v1/` on the aPaste reverse proxy to the dashboard server's IP.
5. To permit edits and deletion, set `DASHBOARD_ALLOW_WRITES=true` after
   securing dashboard administrator authentication. Otherwise the integration
   is read-only.

PHP needs the cURL and mbstring extensions. TLS certificates are verified and
redirects are not followed. Tokens remain on the dashboard server, never in
the browser. The token grants full management access; rotate it on both
servers if compromised. aPaste needs a restart after changing its token.

Errors, including an unavailable service or rejected credentials, are shown
on the aPaste project pages. Existing dashboard authentication and CSRF
protection apply to all page actions. Full API details are in aPaste's README.
