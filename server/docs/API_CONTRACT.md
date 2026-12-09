> Historical Batch 1 checkpoint. For current Batch 2 routes, access and updates, read BATCH2_API.md, BATCH2_ACCESS.md and the current schema dictionary.

# Foundation API contract

The API prefix is `/api/v1`. Only GET health and ready business-prefix routes exist in Batch 1. The root redirects to health; Sanctum also registers its standard CSRF-cookie support route. Generic filesystem serving is disabled; no storage download endpoint is exposed. Business endpoints are deliberately absent; no scaffold endpoint pretends to log a user in or grade an examination.

## Success

```json
{
  "success": true,
  "message": "The API process is running.",
  "data": { "status": "alive" },
  "meta": { "request_id": "server-generated-uuid" }
}
```

`X-Request-ID` matches the JSON metadata. The server generates it rather than trusting caller input. Endpoint messages may differ, but clients should use status/code fields for logic instead of matching English text.

## Failure

```json
{
  "success": false,
  "message": "The submitted data is invalid.",
  "code": "VALIDATION_FAILED",
  "errors": { "email": ["The email field must be a valid email address."] },
  "meta": { "request_id": "server-generated-uuid" }
}
```

Codes prepared by the renderer: BAD_REQUEST/400, UNAUTHENTICATED/401, FORBIDDEN/403, NOT_FOUND/404, METHOD_NOT_ALLOWED/405, CONFLICT/409, SESSION_EXPIRED/419, VALIDATION_FAILED/422, RATE_LIMITED/429, SERVER_ERROR/500 and SERVICE_UNAVAILABLE/503. Readiness specifically uses NOT_READY/503. Preserve HTTP headers such as Allow and Retry-After. Unexpected exception messages, SQL, stack traces and file paths are not returned by API error rendering, even when local debug is true.

These response conventions are not completed authorization or concurrency services. Tests raise controlled exceptions to verify rendering; actual account/ownership policies and examination race behavior belong to subsequent batches.

## Lists

`ListQueryRequest` validates page >=1, bounded per_page <=100, a bounded search string, asc/desc direction, and a module-specific sorting allowlist. The base allowlist includes only id; subclasses explicitly list real permitted sort columns. Future controllers use validated values and a scoped query, never arbitrary query-string column names.

`ApiResponse::paginated` accepts a paginator AND explicitly resource-transformed item arrays. Metadata contains current_page, per_page, total and last_page. Do not pass raw question-bank models/relations as student response data. Hidden fields on models are defense in depth, not a student-safe serialization contract: even the presence of a key relation can reveal a correct answer.

## Transport, logging and session preparation

Responses carry nosniff, DENY frame policy and a no-referrer policy; API responses use no-store/private cache policy. Request logs include server correlation ID, HTTP method, route template, status and measured duration. Raw URL parameters, request bodies, credentials and session headers are not added to these request-metadata logs. The daily channel uses JSON formatting. Framework diagnostic exception logs remain restricted server-side and need production log-access/redaction review.

CORS accepts only configured frontend origins with credential support. A single configured allowed origin can be emitted as a constant even for a different requesting origin; the browser rejects that mismatch. This is not a CORS bypass. CORS is a browser rule, not authentication or an object-authorization mechanism.

Sanctum's stateful API middleware prepares cookie-session/CSRF handling. No token-issuing code, HasApiTokens trait, PAT migration or authentication endpoints are supplied. Named API throttling is registered for later protected/business groups; health probes intentionally do not depend on it.

No HSTS/trusted-proxy wildcard is enabled for an unconfigured deployment. Production HTTPS, secure-cookie settings and actual proxy addresses must be configured during deployment; APP_DEBUG must be false.
