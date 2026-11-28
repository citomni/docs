# CitOmni Documentation

citomni/docs is the entry point for understanding, using and developing CitOmni as one framework. It holds the concepts, contracts and technical standards that span packages, and it leads to the documentation that each package and the guide trees own.

The documentation is being rewritten to follow the [CitOmni Documentation Contract](./contribute/documentation-contract.md). The documentation from before the rewrite is kept at the tag [`pre-rewrite`](https://github.com/citomni/docs/tree/pre-rewrite).

## Where to start

- Writing application code or a package: The guide trees [citomni/demo-app](https://github.com/citomni/demo-app) and [citomni/demo-provider](https://github.com/citomni/demo-provider) show how each kind of file is written, with tested reference code.
- Standards for every repository: [contribute/](./contribute/README.md).
- How `$app->cfg` behaves and how code reads it: [Cfg Access](./reference/cfg-access.md).
- How CitOmni works: [concepts/](./concepts/README.md).

<!-- AUTO-INDEX:BEGIN -->

## Index

### [concepts](./concepts/README.md)

- [CitOmni Architecture](./concepts/architecture.md)
- [Runtime Modes - CitOmni Application Kernel](./concepts/runtime-modes.md)

### [contribute](./contribute/README.md)

- [CitOmni Code Documentation Guide](./contribute/code-documentation-guide.md)
- [CitOmni Coding & Documentation Conventions](./contribute/CONVENTIONS.md)
- [CitOmni Documentation Contract](./contribute/documentation-contract.md)
- [CitOmni Testing Guide](./contribute/testing-guide.md)

### [reference](./reference/README.md)

- [Cfg Access - CitOmni Kernel](./reference/cfg-access.md)

### [reports](./reports/README.md)

- [Capacity & "Green by Design" Test Report (CitOmni HTTP front page)](./reports/2025-10-02-capacity-and-green-by-design.md)

### [research](./research/README.md)

- [Against the Entity-Attribute-Value default: A case for relational core design with controlled semi-structured extension](./research/against-the-eav-default-a-case-for-relational-core-design-with-controlled-semi-structured-extension.md)
- [Transport-Agnostic Action Layering in Performance-Constrained Web Frameworks](./research/transport-agnostic-action-layering-2026-03-09.md)

<!-- AUTO-INDEX:END -->
