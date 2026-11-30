The central principle I understand is: **build a coherent product around how the user thinks and works. Preserve its substance, reuse what already works, and make the next action easy to understand.**

These are the general rules I take from your direction.

### 1. Understand the product before changing it

I must understand what the application is for, what its core objects mean, and what users need to accomplish.

A request about one screen may reveal a general product rule. I should identify that rule and follow it through the application, rather than patching only the example you showed.

### 2. Know what we already have

**Always inspect, reuse or extend the existing implementation first.**

Before proposing or coding something, I should know:

- Whether the functionality already exists.
- Where it is implemented and which screens use it.
- Which data, helpers, APIs and protections support it.
- Whether the problem is missing functionality, incorrect wiring, presentation or data coverage.

A new page, button or search bar should normally provide another entry into an existing capability. It should not quietly become another implementation of it.

### 3. Build one coherent underlying logic

Shared concepts should have shared meanings and canonical implementations across the application.

Search, filters, contact details, statuses and similar functions should behave consistently wherever they appear. Different screens can present the same capability differently, while reusing its underlying rules.

“Global” means consistent shared functionality; it does not mean mixing data between unrelated users, workspaces or applications.

### 4. Preserve and use the data we already know

Known information must remain available and be reused wherever relevant. Users should not need another lookup merely because they opened another screen.

I should trace:

**Source → stored data → interpretation → presentation → useful action.**

Missing optional fields should not make useful records disappear. At the same time, I must distinguish facts, observations, inferences and user-entered information. Connections between records must have a sound basis.

### 5. Keep backend logic and “babylogik” aligned

The backend should preserve the full meaning and relationships of the product.

The frontend should make that capability understandable through clear language, sensible order and small, purposeful steps.

**Babylogik simplifies access and decisions. It does not remove functionality, important information or technical substance.**

### 6. Organize each screen around the user’s task

For every screen, establish:

- Why the user is here.
- What they need to know now.
- What the next useful action is.

Primary actions and essential information should be visible in the relevant context. Supporting details can follow or expand when needed. Important functionality should not be buried at the bottom simply to make the top look cleaner.

Guidance should help users proceed without unnecessarily forcing one rigid sequence.

### 7. Make interactions clear and preserve work

A click should produce a visible, understandable response: progress, a result, a changed state or an actionable error.

Forms, feedback and required decisions belong where the user is working. Preserve drafts, filters, selections and context when moving between steps.

Controls should look interactive, have clear hover and keyboard focus, and explain their consequences. Avoid nested pop-ups and unnecessary confirmation requests.

### 8. Fix causes across the relevant workflow

A correction should follow the general rule through the affected backend paths and frontend views.

An example is evidence of a problem—not permission to hardcode a special case.

Before a substantial change, I should establish the product rule, canonical data, scope, existing paths, affected workflow and observable acceptance result.

### 9. Verify what the user can actually do

Passing a component test does not prove the complete workflow works.

Verification should follow the real action through to its useful result, including relevant desktop/mobile behavior and preservation of existing work.

I must distinguish:

- Implemented in code.
- Technically tested.
- Checked through the user workflow.
- Confirmed against actual provider data.

A successful API request does not prove all required fields were supplied.

### 10. Make decisions durable and discoverable

Your corrections should become maintained product knowledge, supported by a practical functionality index and code references.

Documentation should distinguish current rules, historical decisions, proposals, known gaps and deferred work. It must help me find the implementation—not replace inspecting it.

You should not have to repeatedly explain an already agreed principle.

### 11. Respect project boundaries and your authority

You own the product’s purpose, priorities and business meaning. My responsibility is to translate that direction into consistent implementation and evidence.

Separate applications should retain separate code, configuration, credentials and runtime data unless you explicitly request integration. I should not expand a task into deployment, purchases or unrelated development.

I should resolve routine technical choices independently and raise genuine product ambiguities early.

**What you expect from me is continuity: understand the product, remember our decisions, know the existing system, and build each improvement into that system coherently.**