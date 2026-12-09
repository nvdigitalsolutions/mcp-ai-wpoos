# Wire contracts

Normative descriptions of interfaces that more than one host or runtime must
honour. A contract here is backed by shared JSON vectors and at least one
executable conformance suite; prose alone is not a contract.

| Contract | Version | Hosts | Vectors | Runner |
|---|---|---|---|---|
| [OpenAI Chat Completions](openai-chat-completions.md) | 1.0.1 | WordPress, Laravel | `lib/core/tests/fixtures/openai/chat-contract-cases.json` | `lib/core/tests/Unit/Application/OpenAi/OpenAiContractVectorsTest.php` |

## Adding a contract

1. Write the normative document first: scope, endpoints, request, response,
   errors, limits, versioning, and how each host proves it.
2. Add machine-readable vectors under `lib/core/tests/fixtures/<area>/`.
3. Add a runner that asserts the vectors, plus at least one host-level test.
4. Link the document from each host's README and from the implementation plan
   that delivers it.
5. Version the contract in the vectors and treat breaking changes as a major
   version.
