# Cloud review of the shared SMS inbox

Use the network-enabled Fable 5.2 environment connected to KrisYarno/2FAuth-SMSFork. Start from feature/shared-sms-inbox (or apply the supplied git-format patch to b3180c84). Work on a review branch in this fork. The deliverable is a tested build for local evaluation. Use synthetic provider responses and a disposable database.

1. Check that an ordinary signed-in user can open SMS inbox from Accounts and Start. Verify mobile and desktop layouts, refresh, empty and unavailable states, multiline text, and expiry of a browser session.
2. Run the Laravel tests, including tests/Feature/SmsInboxTest.php. Verify a direct guest request cannot fetch messages, only the configured rental is queried, provider failure stays local to SMS and responses containing messages carry no-store.
3. Build the Vue assets with the matching sibling 2FAuth-Components workspace required by package.json. Check that the production image serves the newly built bundle. Record the component revision, build commands, image tag and test results. Compare the fork base with the owner's deployed version before proposing deployment.
4. Commit fixes and assets required by the fork's build workflow to the fork-only review branch. Return its name and commit ID. Production deployment and releases require separate direction.
