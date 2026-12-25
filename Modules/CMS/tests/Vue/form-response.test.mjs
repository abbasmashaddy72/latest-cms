import assert from 'node:assert/strict';
import test from 'node:test';
import { readFormResponse } from '../../resources/assets/js/composables/formResponse.js';

const translate = (key) => key;

test('requires a created JSON acknowledgement before clearing the form', async () => {
    const confirmed = Response.json({ message: 'Received' }, { status: 201 });
    assert.deepEqual(await readFormResponse(confirmed, translate), { saved: true, message: 'Received' });

    for (const response of [
        new Response('<html>Sign in</html>', { status: 200 }),
        Response.json({}, { status: 201 }),
        Response.json({ message: 'Received' }, { status: 200 }),
    ]) {
        assert.deepEqual(await readFormResponse(response, translate), {
            saved: false,
            errors: {},
            message: 'form_unconfirmed',
        });
    }
});

test('keeps validation feedback and uses safe guidance for session, throttling and server errors', async () => {
    const errors = { 'values.email': ['Enter a valid email'] };
    assert.deepEqual(await readFormResponse(Response.json({ errors }, { status: 422 }), translate), {
        saved: false,
        errors,
        message: 'form_check_fields',
    });
    for (const [status, message] of [
        [419, 'form_session_expired'],
        [429, 'too_many_requests'],
        [404, 'form_unavailable'],
        [503, 'form_unconfirmed'],
    ]) {
        const result = await readFormResponse(Response.json({ message: 'private exception' }, { status }), translate);
        assert.equal(result.message, message);
        assert.equal(result.saved, false);
    }
});
