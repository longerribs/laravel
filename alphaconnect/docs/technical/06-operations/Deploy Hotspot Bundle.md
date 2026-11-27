# Deploy Hotspot Bundle

## Summary

Add a production-safe **Deploy Hotspot Bundle** workflow to AlphaConnect. An administrator should be able to create or update a hotspot site, click **Deploy**, and have AlphaConnect generate the site-specific MikroTik servlet bundle, transfer the files to the assigned router, point the correct HotSpot profile at the site directory, verify the result, and record the deployment outcome.

The existing application already generates bundles locally, downloads ZIP files, stores router credentials, inspects RouterOS HotSpot profiles, and updates `html-directory-override`. The missing capability is coordinated file transfer, deployment tracking, verification, and an operator-facing action.

## Current State

- `HotspotBundleGenerator` generates the nine RouterOS files under `public/hotspot/{site_code}`.
- `HotspotSiteController` creates/updates sites and exposes a manual ZIP download.
- `RouterOsClientFactory` creates an API client from the encrypted router credentials.
- `HotspotProfileService` resolves the configured HotSpot server/profile and can set `html-directory-override`.
- Site creation and update regenerate the local bundle through `HotspotPreviewController::syncSiteStaticFiles`.
- No service currently uploads bundle files to MikroTik.
- No deployment history, status, version, checksum, or rollback metadata exists.
- The installed `evilfreelancer/routeros-api-php` package supports RouterOS API queries, but its documented API does not provide a turnkey HTML bundle upload workflow. File transfer must be isolated and verified against the target RouterOS versions.

## Goals

1. Provide a clear **Deploy Hotspot Bundle** action for a configured site.
2. Generate and upload only the site-specific, approved RouterOS files.
3. Automatically configure the assigned HotSpot profile to use the site directory.
4. Verify connectivity, uploaded files, profile configuration, and basic bundle integrity.
5. Make failures visible and retryable without leaving a partially deployed production state.
6. Preserve the existing ZIP download as a manual/offline fallback.
7. Record enough deployment history to diagnose and roll back a bad deployment.

## Non-Goals

- Do not automatically create arbitrary MikroTik accounts or alter unrelated router configuration.
- Do not replace the existing FreeRADIUS authentication/accounting flow.
- Do not deploy Laravel Blade pages directly to MikroTik.
- Do not silently overwrite a production bundle without an explicit deployment operation and audit record.
- Do not assume every RouterOS version supports the same file-transfer mechanism.

## Proposed User Workflow

### Initial setup

1. Register the MikroTik router in AlphaConnect with its management endpoint, API credentials, API port, and TLS setting.
2. Create the hotspot site with a unique RouterOS-safe `site_code`.
3. Assign the router, HotSpot server name, HotSpot profile, portal URL, and theme.
4. Use **Verify Connection** to confirm that AlphaConnect can reach the router and resolve the configured HotSpot profile.

### Deployment

1. Click **Deploy Hotspot Bundle** on the site.
2. Show a confirmation containing the router, site code, target directory, HotSpot server/profile, theme, and expected file count.
3. Queue the deployment job.
4. Generate the bundle into a temporary, isolated build directory.
5. Validate the generated file list and contents before connecting to the router.
6. Transfer the files to a versioned or staging directory on the router.
7. Verify that the expected files exist and are readable.
8. Update `html-directory-override` to the deployed site directory.
9. Re-read the RouterOS profile and verify that it points to the expected directory.
10. Mark the deployment successful and display the deployment summary.

### Update/redeploy

Theme or site configuration changes should regenerate local files as they do today. The UI should show that the local bundle is newer than the deployed version and offer **Redeploy**. A failed deployment should offer **Retry** and **Download ZIP**.

## Technical Design

### 1. Deployment orchestration

Create a dedicated deployment service, for example `HotspotBundleDeploymentService`, responsible for orchestration only:

- validate site/router/profile prerequisites;
- call `HotspotBundleGenerator`;
- calculate file metadata and a deployment version/hash;
- call a file-transfer adapter;
- call `HotspotProfileService` to update the profile;
- verify the final RouterOS state;
- write deployment status and audit information;
- clean temporary local files.

Keep generation, transfer, RouterOS profile configuration, and persistence as separate collaborators so each part can be tested independently.

### 2. File transfer adapter

Introduce an interface such as `RouterOsFileTransport` with operations for:

- creating or preparing the target directory;
- uploading a file safely;
- listing or reading remote file metadata;
- removing a failed staging directory when supported;
- optionally promoting a staged directory to the active directory.

Implement the first transport only after testing against the RouterOS versions used in production. Candidate transports are:

- RouterOS API file operations, if the installed client and target RouterOS versions support binary-safe upload reliably;
- SFTP/SSH where enabled and operationally approved;
- MikroTik FTP as a controlled fallback where SFTP is unavailable.

Do not embed transport-specific commands in the controller or job. The production transport must support binary-safe transfer, timeouts, authentication, and useful error messages.

### 3. Staging and atomic activation

Prefer a versioned directory such as:

```text
hotspot/{site_code}/releases/{deployment_version}/
```

Upload and verify the complete bundle before changing the active profile. Then set `html-directory-override` to the verified directory. If RouterOS only supports the simpler directory layout in the deployed environment, use:

```text
hotspot/{site_code}/
```

but upload files to temporary names, verify them, and update the profile only after all files are present. Preserve the previous directory until the new deployment is confirmed.

The exact RouterOS directory semantics must be confirmed on a test router before implementation is finalized.

### 4. Deployment persistence

Add a `hotspot_deployments` table, or equivalent fields plus a history table, containing at least:

- `id`;
- `tenant_id`;
- `hotspot_site_id`;
- `router_id`;
- deployment status: `queued`, `running`, `succeeded`, `failed`, `rolled_back`;
- deployment version or UUID;
- target directory;
- previous directory/profile value;
- generated file manifest and checksums;
- RouterOS profile/server identifiers where available;
- error code and sanitized error message;
- started/completed timestamps;
- initiating user ID;
- retry count.

Never store router passwords or generated file contents in deployment logs.

### 5. Queueing and concurrency

Create a queued job such as `DeployHotspotBundle`. Configure a site-level lock so two deployments for the same site cannot run concurrently. Use bounded retries for transient connection failures, with backoff. Do not blindly retry validation failures or authentication failures.

The job should be idempotent: rerunning the same deployment version should either safely complete or report that it is already deployed. A deployment must not change the profile directory until the complete target bundle has passed verification.

### 6. Controller and routes

Add an authenticated, authorized endpoint for deployment, for example:

```text
POST /hotspot/sites/{site}/deploy
```

Also consider:

```text
POST /hotspot/sites/{site}/verify-router
GET  /hotspot/sites/{site}/deployments
POST /hotspot/deployments/{deployment}/retry
POST /hotspot/deployments/{deployment}/rollback
```

The controller should validate authorization and dispatch the job. It should not perform the network upload synchronously.

### 7. Admin interface

On the hotspot sites screen, show:

- current deployment status;
- deployed directory;
- last successful deployment time;
- deployed version/hash;
- router/profile target;
- local bundle newer/older indicator;
- **Deploy**, **Redeploy**, **Verify**, **Download ZIP**, and **Deployment history** actions as appropriate.

Display progress as status updates, not a request that waits for the router operation. Show actionable failure messages such as “API connection refused,” “HotSpot profile not found,” or “file verification failed.” Avoid exposing credentials or raw router responses to ordinary users.

### 8. Verification rules

Before deployment:

- site exists and is active or explicitly approved for deployment;
- router is assigned and has a usable endpoint and credentials;
- `site_code` is sanitized and cannot escape the hotspot directory;
- portal URL is valid and uses HTTPS in production unless explicitly overridden;
- required RouterOS views exist;
- generated bundle contains exactly the supported required files;
- generated pages contain the expected site code and portal URL;
- obsolete legacy files are not included.

After file transfer:

- every required file exists remotely;
- file sizes/checksums match where RouterOS exposes sufficient metadata;
- no temporary files remain in the active directory;
- the profile points to the expected directory;
- the target HotSpot server still resolves to the expected profile.

End-to-end browser testing should confirm that the router serves `login.html` and redirects to the expected portal URL. This cannot be fully simulated by a Laravel unit test alone.

## Security Requirements

- Reuse the encrypted `Router.secret_key` cast; never add plaintext credentials to deployment records or logs.
- Restrict deployment actions by tenant and authorization policy.
- Limit router management access to approved networks and encrypted API/SSH/FTP transports where available.
- Use strict site-code validation and path normalization to prevent directory traversal.
- Treat router responses and uploaded file names as untrusted input in logs and UI.
- Require explicit confirmation before changing a profile currently used by active clients.
- Audit who deployed, to which router, which site, and which version.
- Use least-privilege RouterOS credentials capable of file transfer, profile inspection, and profile update only.

## Failure and Recovery Behavior

| Failure | Expected behavior |
| --- | --- |
| Missing router credentials | Reject before queueing; explain which setting is missing |
| Router unreachable | Mark failed; allow retry; leave active profile unchanged |
| Wrong API/TLS configuration | Mark failed with sanitized connection guidance |
| HotSpot server/profile missing | Mark failed; leave active profile unchanged |
| One file upload fails | Do not activate new directory; clean staging files when possible |
| Verification mismatch | Do not change profile; preserve previous active deployment |
| Profile update fails after upload | Keep previous profile value; mark deployment requiring cleanup/retry |
| Browser closes during deployment | Job continues; status remains queryable |
| Duplicate deployment clicks | Disable while queued/running and enforce a server-side lock |
| Theme changed during deployment | Capture a deployment version and deploy the generated snapshot, not mutable live state |
| Router has insufficient storage | Fail before activation and report storage error |
| RouterOS version differs | Run capability checks and use a compatible transport or require manual ZIP deployment |

## Implementation Sequence

1. Confirm target RouterOS versions, enabled services, directory semantics, and approved transfer protocol on a non-production router.
2. Add tests for bundle manifest generation, site-code/path validation, and deployment preflight rules.
3. Add deployment migrations/models and status relationships.
4. Implement the file-transfer interface and a tested transport adapter.
5. Implement the deployment orchestration service with staging, verification, and profile activation.
6. Add the queued deployment job, locking, retry policy, and sanitized logging.
7. Add controller routes, authorization, and deployment status endpoints.
8. Add the admin UI actions, confirmation dialog, status display, and deployment history.
9. Preserve and test the existing ZIP download fallback.
10. Test successful deployment, failed transfer, failed profile update, retry, rollback, duplicate dispatch, and tenant isolation.
11. Perform a controlled deployment on a test router, then one production router, and document the required MikroTik permissions/services.

## Testing Plan

### Unit tests

- manifest contains the exact supported files;
- legacy files are excluded;
- site codes map to safe directory names;
- missing router/profile configuration fails preflight;
- checksum and manifest generation are deterministic;
- deployment state transitions reject invalid transitions;
- duplicate site deployments are locked.

### Integration tests

- mocked transport uploads all files and verifies them;
- mocked RouterOS profile service updates and re-reads the directory;
- upload failure does not activate the new directory;
- profile update failure preserves the previous target;
- job retries transient failures and stops on permanent failures;
- authorization prevents cross-tenant deployment.

### Router acceptance tests

- API and transfer services are enabled and restricted;
- files appear under the expected MikroTik `hotspot` directory;
- the assigned profile has the expected `html-directory-override`;
- RouterOS serves `login.html`, `redirect.html`, `status.html`, and `logout.html`;
- RouterOS substitution variables remain intact;
- the portal receives the correct site context;
- active client login and logout flows still work;
- rollback restores the prior working bundle.

## Documentation Updates

Update the hotspot deployment README and admin documentation with:

- router prerequisites and least-privilege permissions;
- supported RouterOS versions and transfer transports;
- how to verify API/TLS/FTP/SFTP connectivity;
- the one-click deployment workflow;
- manual ZIP fallback steps;
- rollback and recovery instructions;
- warning that profile changes affect live hotspot traffic.

## Open Questions

1. Which RouterOS major/minor versions are in production?
2. Is FTP, SFTP/SSH, or RouterOS API file transfer permitted by the network/security policy?
3. Should deployment create the RouterOS HotSpot server/profile when missing, or only configure existing objects?
4. Should each site use a stable directory or versioned release directories?
5. Should deployment require the site to be `active`, or may an inactive site be staged?
6. Which users/roles may deploy or roll back production bundles?
7. Is there a queue worker available in production for asynchronous jobs?
8. How should old remote releases be retained and cleaned up?
9. Does the application need a post-deployment HTTP/browser smoke test, or is RouterOS file/profile verification sufficient?
10. Should theme changes automatically dispatch deployment, or only mark the site as “deployment pending”?

## Acceptance Criteria

- An authorized administrator can click **Deploy Hotspot Bundle** for a configured site.
- AlphaConnect generates and transfers the correct site bundle without manual file copying.
- The correct RouterOS profile is updated only after the files pass verification.
- The UI exposes queued, running, successful, and failed states.
- A failed deployment leaves the previously active profile unchanged whenever possible.
- Deployment history identifies the site, router, version, user, result, and error details without exposing secrets.
- The ZIP download remains available as a manual fallback.
- Tests cover the success path, permanent/transient failures, authorization, retries, and rollback.

## External References Checked

- MikroTik RouterOS API documentation: API connections use TCP `8728`/`8729`; API commands follow RouterOS CLI paths and return `!trap` errors for failed operations.
- `evilfreelancer/routeros-api-php` documentation: supports RouterOS queries, configuration operations, API/SSL connection settings, timeouts, and SSH export configuration; no documented turnkey HTML bundle upload API was identified.
