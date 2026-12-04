const assert = require('assert');
const fs = require('fs');
const vm = require('vm');

const source = fs.readFileSync(
    'C:\\xampp\\htdocs\\Online product selling system\\verify_email.php',
    'utf8'
);
const scriptMatch = source.match(/<script>\s*([\s\S]*?)\s*<\/script>/);
assert(scriptMatch, 'verification page has an inline fragment handler');
assert(
    /REQUEST_METHOD'\] === 'POST'/.test(source) &&
        /id="token-status"[^>]*<\?php if \(\$_SERVER\['REQUEST_METHOD'\] === 'POST'\): \?>hidden/.test(source),
    'verification POST responses hide the initial-link hint'
);
assert(
    /id="verify-submit" disabled/.test(source),
    'verification cannot be posted until a valid fragment is parsed'
);
assert(
    /<form method="post" action="verify_email\.php">[\s\S]*?<input type="hidden" name="token" id="account-token"/.test(source),
    'the extracted token is submitted in the expected POST field'
);

function runFragment(hash) {
    const elements = {
        'account-token': { value: '', name: 'token' },
        'token-status': {
            hidden: false,
            textContent: 'Open this page from the verification email in a browser with JavaScript enabled.',
        },
        'verify-submit': { disabled: true },
    };
    const sandbox = {
        location: { hash, pathname: '/verify_email.php' },
        document: {
            title: 'Verify email | Vaarsa',
            getElementById: (id) => elements[id],
        },
        history: {
            replaced: null,
            replaceState(_state, title, path) {
                this.replaced = { title, path };
            },
        },
    };
    vm.runInNewContext(scriptMatch[1], sandbox);
    return { elements, history: sandbox.history };
}

const validToken = 'a'.repeat(64);
const valid = runFragment(`#token=${validToken}`);
assert.strictEqual(valid.elements['account-token'].value, validToken);
assert.strictEqual(valid.elements['account-token'].name, 'token');
assert.strictEqual(valid.elements['token-status'].hidden, true);
assert.strictEqual(valid.elements['verify-submit'].disabled, false);
assert.strictEqual(valid.history.replaced.path, '/verify_email.php');
assert(!valid.history.replaced.path.includes(validToken), 'fragment is removed from browser history');

for (const hash of ['', '#token=short', `#token=${'A'.repeat(64)}`, `?token=${validToken}`]) {
    const invalid = runFragment(hash);
    assert.strictEqual(invalid.elements['account-token'].value, '');
    assert.strictEqual(invalid.elements['token-status'].hidden, false);
    assert.match(invalid.elements['token-status'].textContent, /No valid verification token/);
    assert.strictEqual(invalid.elements['verify-submit'].disabled, true);
}

assert(!JSON.stringify(runFragment('')).includes(validToken), 'invalid-fragment state exposes no token');
console.log('PASS: verification-link client tests (fragment parsing, safe failure, and POST UI state).');
