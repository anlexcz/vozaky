# VZ-04B.1 graphics baseline

Exact source and regression test copies from backup/v1/story at 043f783637899d44a0ee84b600c3fd55fe013b6a. No editor, route or data endpoint is exposed. Legacy numeric version 1 input only; not yet compatible with the current contract. Run `node --test app-v1/graphics/*.test.mjs` with Node 22. Existing rendering tests use mock Canvas, not real PNG output. Future steps adapt events, typography and pagination before admin integration.
