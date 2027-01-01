# EARJON Security Review

## Scope and disposition

Source-level review of authentication, sessions, authorization, CSRF, CORS, headers, rate limiting, uploads, SQL, rendering, storage, and configuration. Existing unit tests pass locally, but this is not an independent security assessment or penetration test.

## Positive controls

- SQL identifiers are validated and PDO prepared statements are used for query bindings.
- Passwords use PHP password hashing APIs.
- Sessions use strict mode, cookies-only IDs, non-transitive IDs, HTTP-only cookies, secure-cookie and SameSite configuration.
- Session authentication regenerates the session ID on login.
- CSRF verification compares submitted tokens using `hash_equals`.
- Security headers, CORS allow-list validation, upload validation, and local-filesystem confinement exist.
- Response and request headers reject control characters.
- HTTP JSON parsing rejects invalid JSON and uses exception-safe decoding.
- JavaScript templates reject unsafe protocols and dangerous attributes such as inline handlers and `srcdoc`.

## Security findings

### Critical

No directly exploitable issue was established in the reviewed implementation.

### High

1. **Security middleware is opt-in and defaults are application-specific.**
   Authentication, authorization, CSRF, security headers, CORS, and rate limiting are not automatically composed by the framework. Incorrect application composition can leave state-changing routes unprotected.

   Affected files: `core/Application/Application.php`, `core/Security/*.php`, `core/Auth/*.php`, `core/Console/Generator/ProjectGenerator.php`.

2. **No login attempt protection or account lockout workflow.**
   Authentication can be attempted indefinitely. A login rate-limit middleware can be added externally, but framework account protection is absent.

   Affected files: `core/Auth/AuthManager.php`, `core/Security/RateLimitMiddleware.php`.

3. **Native session manager is not independent of PHP's global session state.**
   It can conflict with sessions started by application code and does not expose complete session policy or cookie configuration.

   Affected file: `core/Auth/NativeSessionManager.php`.

### Medium

1. **No trusted proxy or forwarded-header policy.**
   Correct client IP, HTTPS, and rate-limit behavior behind proxies cannot be configured safely in the core HTTP layer.

   Affected file: `core/Http/Request.php`.

2. **CSRF middleware is an explicit opt-in and only accepts the `X-CSRF-Token` header.**
   Applications must ensure every unsafe request uses it or implement another complete control.

   Affected file: `core/Security/CsrfMiddleware.php`.

3. **CORS middleware needs application-owned origin policy verification.**
   The implementation validates configuration and origins, but deployment callers must choose narrow allowlists and methods.

   Affected file: `core/Security/CorsMiddleware.php`.

4. **In-memory rate limits are not suitable for distributed or multi-worker deployment.**
   Limits can be bypassed by routing between workers or restarting processes.

   Affected files: `core/Security/InMemoryRateLimitStore.php`, `core/Security/RateLimitStoreInterface.php`.

5. **Password reset and email verification are absent.**
   The authentication interface lacks account recovery and verification workflows.

   Affected files: `core/Auth/AuthManager.php`, `core/Auth/AuthenticatableInterface.php`.

6. **Remember-me, API-token authentication, policy classes, and role/permission persistence are absent.**
   A minimal authorization ability registry exists, but there is no complete RBAC/token/policy subsystem.

   Affected files: `core/Auth/Authorizer.php`, `core/Auth/AuthorizationMiddleware.php`.

### Low

1. **No security event audit log abstraction.**
   Authentication and authorization failures are not recorded by framework-defined security events.

2. **No CSP nonce or nonce-aware CSP integration.**
   Security headers provide CSP through a supplied configured header, but no nonce lifecycle exists.

3. **LocalFilesystem follows symlink behavior carefully but has no malware scanning or quarantine.**
   Upload validation and storage confinement reduce risk but do not classify file contents.

## Security testing gaps

- No native MySQL/PostgreSQL security or integration run is present locally.
- No automated browser CSRF, cookie, CSP, CORS, proxy, or session-fixation test is present.
- No brute-force/login-protection test.
- No password-reset, email-verification, remember-me, API-token, or RBAC test because those features do not exist.
- No independent dependency scan or third-party package audit.
- No production TLS or reverse-proxy configuration test.

## Recommended security order

1. Implement trusted proxy configuration and explicit HTTP client identity.
2. Add login attempt protection and a shared rate-limit contract.
3. Add password reset and email verification flows.
4. Add policy/gate and RBAC integration tests.
5. Add API token and remember-me designs only after threat modeling.
6. Add security audit events and CSP nonce support.
7. Obtain an independent security review and deployment test before publication claims.
