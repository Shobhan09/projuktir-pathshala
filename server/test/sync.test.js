import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { after, test } from 'node:test';
import mongoose from 'mongoose';
import { startServer } from './helpers/startServer.js';

/* What the admin or a student changes in the dashboard changes here too, and the coupons and the cash switch of the
   dashboard count in the checkout. A small server answers in the place of the dashboard */
const KEY = 'only-for-the-tests-0123456789abcdef';
const both = (text) => ({ bn: text, en: text });
const course = (id, price) => ({ id, title: `Course ${id}`, category: 'design', type: 'live', price, oldPrice: 900 });
const content = {
    courseCategories: [{ id: 'design', icon: 'x', name: both('Design') }],
    blogCategories: [],
    courses: [course(26, 700), course(27, 800)],
    mentors: [{ id: 'm', name: both('M') }],
    posts: [{ id: 'p', category: 'x', author: 'm', courseId: 26 }],
};
const coupons = {};
let isCashOn = true;
const signIns = [];
const eduex = createServer(async (request, response) => {
    let text = '';
    for await (const part of request) text += part;
    const body = text && JSON.parse(text);
    const answer = (data) => response.end(JSON.stringify(data));
    if (request.url === '/api/site-content') return answer(content);
    if (request.url === '/api/site/payment-settings') return answer({ cash: { isOn: isCashOn } });
    if (request.url === '/api/site/coupon') return answer({ coupon: coupons[body.code] ?? null });
    if (request.url === '/api/site/sign-in') return answer(signIns.push(body) && { status: 'active', address: 'https://dashboard.test/old' });
    return answer({ status: 'active', address: null });
}).listen(0, '127.0.0.1');
await new Promise((resolve) => eduex.once('listening', resolve));
after(() => eduex.close());
Object.assign(process.env, { EDUEX_URL: `http://127.0.0.1:${eduex.address().port}`, DASHBOARD_KEY: KEY });

const { address, openBrowser } = await startServer('projuktir-pathshala-test-sync');
const { hashPassword } = await import('../src/utils/password.js');
const { Order, User } = mongoose.models;

async function dashboard(method, path, body, key = KEY) {
    const response = await fetch(`${address}/api/admin${path}`, {
        method,
        headers: { 'Content-Type': 'application/json', 'X-Dashboard-Key': key },
        body: body && JSON.stringify(body),
    });
    return { status: response.status, data: await response.json() };
}

let count = 0;
async function openStudent() {
    const send = openBrowser();
    count += 1;
    const form = { role: 'student', name: 'Test Student', email: `sync.student${count}@gmail.com`, phone: `017336622${String(count).padStart(2, '0')}`, password: 'first-password' };
    const { status, data } = await send('POST', '/account/sign-up', form);
    assert.equal(status, 201);
    return { send, form, id: data.user.id };
}

const makeOrder = (total, changes) => ({ name: 'Buyer', phone: '01733333333', method: 'cash', items: [{ courseId: 26, mode: 'online' }], total, ...changes });
const two = [{ courseId: 26, mode: 'online' }, { courseId: 27, mode: 'online' }];

async function buy({ send }, total, changes) {
    const { status, data } = await send('POST', '/orders', makeOrder(total, changes));
    assert.equal(status, 201, JSON.stringify(data));
    await Order.updateOne({ number: data.order.number }, { status: 'confirmed' });
    return data.order.number;
}

test('a changed account is the same here', async () => {
    const [student, other] = [await openStudent(), await openStudent()];
    const path = `/users/${student.id}/account`;
    assert.equal((await dashboard('PUT', path, { name: 'Hacker' }, 'wrong')).status, 401);

    const { data } = await dashboard('PUT', path, { name: 'New Name', phone: '+880 1733-662299', email: 'New.Address@gmail.com' });
    assert.deepEqual([data.user.name, data.user.phone, data.user.email], ['New Name', '01733662299', 'new.address@gmail.com']);
    assert.equal((await student.send('GET', '/account')).data.user.name, 'New Name');
    assert.equal((await dashboard('PUT', path, { phone: '' })).data.user.phone, '01733662299'); // everybody has one

    for (const field of ['email', 'phone']) {
        const used = await dashboard('PUT', path, { [field]: other.form[field] });
        assert.equal(used.status, 409);
        assert.ok(used.data.fields[field]);
    }
    for (const wrong of [{ email: 'no' }, { phone: '123' }, { name: 'x' }, { passwordHash: 'plain' }, { passwordHash: { $ne: 1 } }]) {
        assert.equal((await dashboard('PUT', path, wrong)).status, 400, JSON.stringify(wrong));
    }
    const admin = await User.findOne({ role: 'admin' });
    if (admin) assert.equal((await dashboard('PUT', `/users/${admin.id}/account`, { name: 'Other' })).status, 404);
});

test('a new password of the dashboard counts here, and only that one', async () => {
    const student = await openStudent();
    const check = async (password) => (await dashboard('POST', `/users/${student.id}/check-password`, { password })).data.isRight;
    const signIn = (password) => openBrowser()('POST', '/account/sign-in', { login: student.form.email, password });
    assert.deepEqual([await check('first-password'), await check('wrong'), await check({ $ne: 1 })], [true, false, false]);

    const passwordHash = (await hashPassword('second-password')).replace(/^\$2[ab]/, '$2y'); // as PHP writes it
    assert.equal((await dashboard('PUT', `/users/${student.id}/account`, { passwordHash })).status, 200);
    assert.equal((await signIn('second-password')).status, 200);
    // Not with an old password that the dashboard still knows
    assert.equal((await signIn('first-password')).status, 401);
    assert.equal(signIns.length, 0);
});

test('a deleted account is gone, its orders stay', async () => {
    const student = await openStudent();
    const number = await buy(student, 700);
    assert.equal((await dashboard('DELETE', `/users/${student.id}/account`)).status, 200);
    assert.equal((await student.send('GET', '/account')).data.user, null);
    assert.equal((await dashboard('DELETE', `/users/${student.id}/account`)).status, 404);
    assert.equal((await Order.findOne({ number })).status, 'confirmed');
});

test('a course that the admin closes can be bought again', async () => {
    const student = await openStudent();
    const number = await buy(student, 1500, { items: two });
    const change = async (courseId, isOpen, numbers) => (await dashboard('PUT', `/users/${student.id}/courses/${courseId}`, { isOpen, numbers })).data;
    const mine = async () => (await student.send('GET', '/orders')).data.orders.find((order) => order.number === number);

    let answer = await change(26, false);
    assert.deepEqual([answer.orders[0].before, answer.orders[0].status, answer.courses], ['confirmed', 'confirmed', [27]]);
    assert.deepEqual((await mine()).items.map(({ isClosed }) => isClosed ?? false), [true, false]);
    assert.deepEqual((await change(26, false)).orders, []); // twice is no problem

    answer = await change(27, false, ['PP-000000']);
    assert.deepEqual([answer.orders, answer.courses], [[], [27]]);
    answer = await change(27, false, [number]);
    assert.deepEqual([answer.orders[0].status, answer.courses], ['cancelled', []]);

    // Open again: only that course
    answer = await change(27, true);
    assert.deepEqual([answer.orders[0].before, answer.orders[0].status, answer.courses], ['cancelled', 'confirmed', [27]]);
    assert.equal((await student.send('POST', '/orders', makeOrder(800, { items: [two[1]] }))).status, 409);
    await buy(student, 700);
    assert.deepEqual((await change(26, true)).orders, []); // the student has it with the new order
    assert.equal((await dashboard('PUT', `/users/${student.id}/courses/26`, { isOpen: 'yes' })).status, 400);
});

test('an order that was cancelled as a whole opens one course, and all with "Orders"', async () => {
    const student = await openStudent();
    const number = await buy(student, 1500, { items: two });
    await Order.updateOne({ number }, { status: 'cancelled' });
    const path = `/users/${student.id}/courses/26`;
    assert.deepEqual((await dashboard('PUT', path, { isOpen: true, numbers: [] })).data.orders, []);
    const { data } = await dashboard('PUT', path, { isOpen: true, numbers: [number] });
    assert.deepEqual([data.orders[0].status, data.courses], ['confirmed', [26]]);

    const order = await Order.findOne({ number });
    await dashboard('PUT', `/orders/${order.id}`, { status: 'cancelled' });
    const again = await dashboard('PUT', `/orders/${order.id}`, { status: 'confirmed' });
    assert.deepEqual(again.data.courses.sort(), [26, 27]);
});

test('the coupons of the dashboard', async () => {
    const [student, other] = [await openStudent(), await openStudent()];
    const start = { isOpen: true, limit: null, used: 0, courseIds: null };
    Object.assign(coupons, {
        TEN: { ...start, type: 'percentage', value: 10 },
        FIXED: { ...start, type: 'fixed', value: 1000 },
        ONLY27: { ...start, type: 'fixed', value: 100, courseIds: [27] },
        CLOSED: { ...start, type: 'fixed', value: 100, isOpen: false },
        ONCE: { ...start, type: 'fixed', value: 100, limit: 1 },
        FULL: { ...start, type: 'fixed', value: 100, limit: 3, used: 3 },
    });
    const check = async (code, items = two, { send } = student) => (await send('POST', '/orders/coupon', { code, items })).data;

    assert.deepEqual(await check('ten'), { code: 'TEN', discount: 150 });
    assert.deepEqual(await check('FIXED'), { code: 'FIXED', discount: 1000 }); // once for the order
    assert.equal((await check('FIXED', [two[0]])).discount, 700); // never more than the price
    assert.equal((await check('ONLY27')).discount, 100);
    for (const [code, items] of [['ONLY27', [two[0]]], ['CLOSED'], ['FULL'], ['NOTHING']]) {
        assert.ok((await check(code, items)).fields.coupon, code);
    }

    await buy(student, 1400, { items: two, coupon: 'ONLY27' });
    const { items } = await Order.findOne({ coupon: 'ONLY27' }).lean();
    assert.deepEqual(items.map(({ discount }) => discount), [0, 100]);
    assert.ok((await check('ONLY27')).fields.coupon); // one time for each student
    assert.equal((await check('ONLY27', two, other)).discount, 100);

    assert.equal((await other.send('POST', '/orders', makeOrder(600, { coupon: 'ONCE' }))).status, 201);
    assert.ok((await check('ONCE')).fields.coupon); // the only one is used
});

test('cash can be switched off', async (context) => {
    const student = await openStudent();
    isCashOn = false;
    context.mock.timers.enable({ apis: ['Date'], now: Date.now() + 6000 });
    assert.deepEqual((await student.send('GET', '/orders/methods')).data, { methods: [], tests: [] });
    assert.equal((await student.send('POST', '/orders', makeOrder(700))).status, 503);
});

test('an id that the admin closes can not sign in, until it is open again', async () => {
    const student = await openStudent();
    const signIn = (password = student.form.password) => openBrowser()('POST', '/account/sign-in', { login: student.form.email, password });
    const close = (isClosed) => dashboard('PUT', `/users/${student.id}/account`, { isClosed });
    assert.equal((await close('yes')).status, 400);
    assert.equal((await close(true)).status, 200);

    assert.equal((await student.send('GET', '/account')).data.user, null); // signed in before
    assert.equal((await student.send('GET', '/orders')).status, 401);
    const refused = await signIn();
    assert.deepEqual([refused.status, refused.data.message.en], [403, 'This account is closed. Please talk to our office.']);
    assert.equal((await signIn('wrong-password')).status, 401); // nobody else hears it
    assert.equal((await openBrowser()('POST', '/account/sign-up', { ...student.form, phone: '01733662999' })).status, 409);

    await openBrowser()('POST', '/account/forgot-password', { email: student.form.email });
    assert.ok(!(await User.findById(student.id).select('+resetHash')).resetHash);

    assert.equal((await close(false)).status, 200);
    assert.equal((await signIn()).status, 200);
});
