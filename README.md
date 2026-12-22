# Deskline PHP SDK

Deskline unified API client. Zero dependencies.

Install: `composer require deskline/deskline-php:^0.1.0`
Sample and mock tested only. Real-file behaviour is verified only
where deskline.dev states it.

Usage:

```
$client = new Deskline\Client("https://deskline.dev", getenv("DESKLINE_SECRET_KEY"));
$page = $client->listCustomers("conn_...", ["limit"=>5]);
```

Writes send an idempotency key by default. Pass your own or disable
it per call. List methods paginate with stable 24-hour cursors:
use the iterate or list-all helpers. Errors raise a typed error
carrying status, code, message, fix, guide URL, request ID, and
details. Webhook signatures verify against the raw body.

Named list, get, create, and update methods cover 35 record types. All 63 record types and 90 reports are reachable through the generic record and report methods; wave 4 named wrappers are not in this SDK yet. Inputs and outputs are untyped maps or arrays, not typed record models.
Void exists on the 12 posting types that support it. Reports,
inventory, attachments, webhooks, change feed, custom-field
definitions, enterprise, sample, status, and API keys are included.

Unified platform: `listPlatformConnectors`, `getPlatformCoverage`, `previewPlatformDispatch`, `unifiedDispatch` with `iterateUnifiedDispatch` and `listAllUnifiedDispatch` auto-pagination, `getPlatformSettings`, `previewPlatformMapping`, `savePlatformMappings`, `listPlatformScopes`, `savePlatformScopes`, `createVaultSession`, `getVaultSession`, `revokeVaultSession`, `savePlatformVaultEmbed`, `checkPlatformVaultOrigin`, `listPlatformLogs`, `exportPlatformLogs`, and `exportPlatformLogsCsv`. Authenticated platform calls need an account session token as the bearer credential. Public reads are connectors, coverage, scopes, dispatch preview, and mapping preview.
