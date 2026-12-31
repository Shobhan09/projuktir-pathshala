import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { after, test } from 'node:test';
import bcrypt from 'bcryptjs';
import mongoose from 'mongoose';
import { startServer } from './helpers/startServer.js';

/* Students and teachers sign in here and go on to their dashboard in EduEx. This small server answers in its place */
const KEY = 'only-for-the-tests-0123456789abcdef';
const both = (text) => ({ bn: text, en: text });
const eduex = { isWorking: true, accounts: {}, asked: [], emails: [], orders: [], messages: [], added: {}, sessions: {} };
const content = {
    courseCategories: [{ id: 'design', icon: 'fa-solid fa-pen', name: both('Graphic Design') }],
    blogCategories: [],
    courses: [
        { id: 26, title: 'Logo Design', category: 'design', type: 'live', price: 700, oldPrice: 900 },
        {
            ...{ id: 27, title: 'Web Design', category: 'design', type: 'live', price: 800, oldPrice: 900 },
            batches: [
                { name: 'WEB-04', mode: 'online', status: 'full', seats: 9, seatsLeft: 0 },
                { name: 'WEB-05', mode: 'online', status: 'open', seats: 9, seatsLeft: 9 },
                { name: 'WEB-06', mode: 'offline', status: 'upcoming' },
            ],
        },
    ],
    mentors: [{ id: 'm', name: both('M') }],
    posts: [{ id: 'p', category: 'x', author: 'm', courseId: 26 }],
};
const eduexServer = createServer(async (request, response) => {
    const answer = (status, data) => response.writeHead(status).end(JSON.stringify(data));
    if (request.url === '/api/site-content') return answer(200, content);
    if (!eduex.isWorking) return answer(500, {});
    if (request.headers['x-dashboard-key'] !== KEY) return answer(401, {});

    const chunks = [];
    for await (const chunk of request) chunks.push(chunk);
    const body = JSON.parse(Buffer.concat(chunks));
    const kind = request.url.match(/^\/api\/site\/mail\/([\w-]+)$/)?.[1];
    if (kind) return answer(200, eduex.emails.push({ kind, ...body }) && {});
    if (request.url === '/api/site/sign-in') {
        const { password, answer: found } = eduex.added[body.email] ?? {};
        if (!password || password !== body.password) return answer(200, { status: 'wrong' });
        if (!body.account) return answer(200, found);
        if (found.isTaken) return answer(200, { status: 'wrong' });
        eduex.accounts[body.account] = { status: 'active', reason: '' };
        return answer(200, { status: 'active' });
    }
    if (request.url === '/api/site/session') {
        const student = eduex.sessions[request.headers.cookie?.match(/edx=(\w+)/)?.[1]];
        if (!student) return answer(200, { account: null, user: null });
        if (body.account && !student.isTaken) {
            student.account ??= body.account;
            eduex.accounts[body.account] = { status: 'active', reason: '' };
        }
        return answer(200, { account: student.account ?? null, user: student.account ? null : student.user });
    }
    if (request.url === '/api/site/orders') return answer(200, eduex.orders.push(body) && {});
    if (request.url === '/api/site/messages') return answer(200, eduex.messages.push(body) && {});
    const id = request.url.split('/').at(-1);
    eduex.asked.push(body);

    if (!eduex.accounts[id] && !body.isNew) return answer(404, {});
    if (body.email === 'used.email@gmail.com') return answer(409, {});
    eduex.accounts[id] ??= { status: body.role === 'teacher' ? 'pending' : 'active', reason: '' };
    const { status } = eduex.accounts[id];
    return answer(200, { ...eduex.accounts[id], address: status === 'active' ? `https://dashboard.test/${id}` : null });
}).listen(0, '127.0.0.1');
await new Promise((resolve) => eduexServer.once('listening', resolve));
after(() => eduexServer.close());

process.env.EDUEX_URL = `http://127.0.0.1:${eduexServer.address().port}`;
process.env.DASHBOARD_KEY = KEY;
const { address, openBrowser } = await startServer('projuktir-pathshala-test-dashboard');

let phone = 1711223300;
const account = (role, email) => ({
    role,
    name: `Test ${role}`,
    email,
    phone: `0${(phone += 1)}`,
    password: 'test-password',
    ...(role === 'teacher' && { subject: 'design', experience: '1 – 3 years' }),
});

test('a student goes on to the dashboard, with the courses that are paid', async () => {
    assert.equal((await openBrowser()('POST', '/account/dashboard')).status, 401);

    const student = openBrowser();
    const { data } = await student('POST', '/account/sign-up', account('student', 'student.one@gmail.com'));
    assert.equal(eduex.asked.at(-1).isNew, true); // the admin sees the student at once
    assert.ok(eduex.accounts[data.user.id]);
    assert.equal(data.user.status, 'active');
    const order = (number, status, courseId) => ({
        number, status, user: data.user.id, name: 'x', phone: 'x', email: 'x', total: 0,
        items: [{ courseId, title: 'x', mode: 'online', price: 0 }],
    });
    await mongoose.models.Order.create([order('1', 'confirmed', 26), order('2', 'pending', 3), order('3', 'confirmed', 26)]);

    const answer = await student('POST', '/account/dashboard');
    assert.equal(answer.data.address, `https://dashboard.test/${data.user.id}`);
    const settings = await student('POST', '/account/dashboard', { page: 'settings' });
    assert.equal(settings.data.address, `https://dashboard.test/${data.user.id}?page=settings`);
    const unknown = await student('POST', '/account/dashboard', { page: 'https://other.test' });
    assert.equal(unknown.data.address, `https://dashboard.test/${data.user.id}`);
    const { password, passwordHash, ...sent } = eduex.asked.at(-1);
    assert.equal(password ?? passwordHash, undefined);
    assert.deepEqual([sent.role, sent.isNew, sent.courses], ['student', false, [26]]);
    // What was paid, for the payments there: only the confirmed orders
    assert.deepEqual(sent.orders.map(({ number }) => number).sort(), ['1', '3']);
    assert.deepEqual(sent.orders[0].items, [{ courseId: 26, price: 0 }]);
    await student('POST', '/account/dashboard');
    assert.equal(eduex.asked.at(-1).isNew, false);
});

/* The newest link in the emails to a new teacher. The answer to the browser does not wait for the email */
async function findLink(email, count = 1) {
    const find = () => eduex.emails.filter((item) => item.kind === 'verify-email' && item.email === email);
    for (let i = 0; i < 40 && find().length < count; i += 1) await new Promise((resolve) => setTimeout(resolve, 25));
    assert.equal(find().length, count);
    return find().at(-1).link;
}

async function openEmail(browser, email) {
    const secret = (await findLink(email)).split('#')[1];
    const answer = await browser('POST', '/account/verify-email', { secret });
    assert.equal(answer.status, 200, JSON.stringify(answer.data));
    return answer.data.user;
}

test('a new teacher first opens the link in our email', async () => {
    const teacher = openBrowser();
    const form = account('teacher', 'wrong.address@gmail.com');
    const { data } = await teacher('POST', '/account/sign-up', form);
    const first = await findLink(form.email);
    assert.match(first, /^https?:\/\/[^/]+\/sign-in\?mode=verify#[\w-]{43}$/);
    const asked = eduex.asked.length;
    assert.deepEqual((await teacher('POST', '/account/dashboard')).data, { status: 'unverified', reason: '', address: null });
    assert.equal(eduex.asked.length, asked);
    assert.equal((await openBrowser()('POST', '/account/sign-in', { login: form.email, password: form.password })).data.user.status, 'unverified');

    // The address was wrong: the link goes to the right one, and the first link does not work any more
    const send = (email) => teacher('POST', '/account/verify-email/send', { email });
    assert.equal((await openBrowser()('POST', '/account/verify-email/send', { email: form.email })).status, 401);
    assert.equal((await send('no email')).status, 400);
    assert.equal((await send('teacher.taken@gmail.com')).status, 200);
    for (const used of ['student.one@gmail.com', 'used.email@gmail.com']) {
        const answer = await send(used);
        assert.equal(answer.status, 409);
        assert.ok(answer.data.fields.email);
    }
    assert.equal((await teacher('GET', '/account')).data.user.email, 'teacher.taken@gmail.com');
    assert.deepEqual([eduex.accounts[data.user.id].status, eduex.emails.some(({ kind, email }) => kind === 'welcome-teacher' && email === form.email)], ['pending', false]);
    const verify = (secret) => openBrowser()('POST', '/account/verify-email', { secret });
    for (const wrong of [first.split('#')[1], undefined, { $ne: null }, 'x'.repeat(43)]) assert.equal((await verify(wrong)).status, 410);

    const link = await findLink('teacher.taken@gmail.com');
    await mongoose.models.User.updateOne({ email: 'teacher.taken@gmail.com' }, { verifyUntil: new Date(Date.now() - 1000) });
    assert.equal((await verify(link.split('#')[1])).status, 410);
    await send('teacher.taken@gmail.com');
    const secret = (await findLink('teacher.taken@gmail.com', 2)).split('#')[1];
    assert.equal((await verify(secret)).data.user.status, 'pending');
    assert.equal((await verify(secret)).status, 410); // used
    await teacher('POST', '/account/dashboard');
    assert.deepEqual([eduex.asked.at(-1).isVerified, eduex.asked.at(-1).email], [true, 'teacher.taken@gmail.com']);

    // After that the address stays
    assert.equal((await send('another.one@gmail.com')).data.user.email, 'teacher.taken@gmail.com');
});

test('a teacher waits until the admin approves', async () => {
    const teacher = openBrowser();
    const { data } = await teacher('POST', '/account/sign-up', account('teacher', 'teacher.one@gmail.com'));
    assert.equal(data.user.status, 'unverified');
    assert.deepEqual([eduex.asked.at(-1).subject, eduex.asked.at(-1).isVerified], ['Graphic Design', false]);
    await openEmail(teacher, data.user.email);
    assert.deepEqual((await teacher('POST', '/account/dashboard')).data, { status: 'pending', reason: '', address: null });

    eduex.accounts[data.user.id].status = 'active';
    assert.ok((await teacher('POST', '/account/dashboard')).data.address);
    assert.equal((await teacher('GET', '/account')).data.user.status, 'active');

    delete eduex.accounts[data.user.id]; // the admin deleted it
    assert.equal((await teacher('POST', '/account/dashboard')).data.status, 'rejected');
});

test('an email of the dashboard can not be taken over', async () => {
    for (const role of ['teacher', 'student']) {
        const { status, data } = await openBrowser()('POST', '/account/sign-up', account(role, 'used.email@gmail.com'));
        assert.equal(status, 409);
        assert.ok(data.fields.email); // the form shows it at the email
        assert.equal(await mongoose.models.User.countDocuments({ email: 'used.email@gmail.com' }), 0);
    }
});

test('an application is sent later when the dashboard was off', async () => {
    const late = openBrowser();
    eduex.isWorking = false;
    const { status, data } = await late('POST', '/account/sign-up', account('teacher', 'late.teacher@gmail.com'));
    assert.equal(status, 201);
    await new Promise((resolve) => setTimeout(resolve, 500)); // the email of the sign-up fails too
    eduex.isWorking = true;
    await late('POST', '/account/verify-email/send', { email: 'late.teacher@gmail.com' });
    await openEmail(late, 'late.teacher@gmail.com');
    assert.equal((await late('POST', '/account/dashboard')).data.status, 'pending');
    assert.ok(eduex.accounts[data.user.id]);
});

test('a forgotten password: a link by email, once and only for an hour', async () => {
    const send = openBrowser();
    const old = openBrowser();
    const email = 'forgot@company.com';
    await old('POST', '/account/sign-up', account('student', email));
    const resetEmails = () => eduex.emails.filter(({ kind }) => kind === 'reset-password');
    const askLink = async (address = email) => {
        const { status, data } = await send('POST', '/account/forgot-password', { email: address });
        return { status, data, secret: resetEmails().at(-1)?.link.split('#')[1] };
    };
    const change = (secret, password = 'new-password') => send('POST', '/account/reset-password', { secret, password });
    const canSignIn = async (password) =>
        (await openBrowser()('POST', '/account/sign-in', { login: email, password })).status === 200;

    // The same answer without an account, and no email
    const unknown = await askLink('nobody@gmail.com');
    const first = await askLink(' FORGOT@company.com ');
    assert.deepEqual([unknown.status, unknown.data], [first.status, first.data]);
    assert.equal(resetEmails().length, 1);
    assert.equal(resetEmails()[0].email, email);
    assert.equal(resetEmails()[0].language, 'en');
    assert.match(resetEmails()[0].link, /^https?:\/\/[^/]+\/sign-in\?mode=reset#[\w-]{43}$/);
    const saved = await mongoose.models.User.findOne({ email }).select('+resetHash').lean();
    assert.ok(!JSON.stringify(saved).includes(first.secret)); // only its hash is in the database

    // Only the newest link, and only with a good password
    const { secret } = await askLink();
    assert.equal((await change(first.secret)).status, 410);
    assert.equal((await change(secret, 'short')).status, 400);
    for (const wrong of [undefined, null, '', { $ne: null }, 'x'.repeat(43)]) {
        assert.equal((await change(wrong)).status, 410);
    }
    assert.ok(await canSignIn('test-password'));

    await new Promise((resolve) => setTimeout(resolve, 1100)); // a cookie knows only whole seconds
    const changed = await change(secret);
    assert.equal(changed.status, 200);
    assert.equal((await send('GET', '/account')).data.user.email, email); // signed in
    assert.equal((await old('GET', '/account')).data.user, null); // everybody else is signed out
    assert.ok(await canSignIn('new-password'));
    assert.ok(!(await canSignIn('test-password')));
    assert.equal((await change(secret)).status, 410); // used

    const late = await askLink();
    await mongoose.models.User.updateOne({ email }, { resetUntil: new Date(Date.now() - 1000) });
    assert.equal((await change(late.secret)).status, 410);
});

test('the wishlist is in the account of the student', async () => {
    const student = openBrowser();
    assert.equal((await student('PUT', '/account/wishlist/26')).status, 401);
    const { data } = await student('POST', '/account/sign-up', account('student', 'wishlist@gmail.com'));
    assert.deepEqual(data.user.wishlist, []);

    assert.deepEqual((await student('PUT', '/account/wishlist/26')).data.user.wishlist, [26]);
    assert.deepEqual((await student('PUT', '/account/wishlist/26')).data.user.wishlist, [26]); // not twice
    assert.deepEqual((await student('GET', '/account')).data.user.wishlist, [26]);
    for (const wrong of ['999', 'abc', '-1', '26.5']) {
        assert.equal((await student('PUT', `/account/wishlist/${wrong}`)).status, 404, wrong);
    }

    // The dashboard asks with its key
    const list = `${address}/api/admin/users/${data.user.id}/wishlist`;
    const headers = { 'X-Dashboard-Key': KEY };
    assert.equal((await fetch(list)).status, 401);
    const { items } = await (await fetch(list, { headers })).json();
    assert.deepEqual(items.map(({ id, title, price }) => [id, title, price]), [[26, 'Logo Design', 700]]);
    assert.equal((await fetch(`${list}/26`, { method: 'DELETE', headers })).status, 200);
    assert.deepEqual((await student('GET', '/account')).data.user.wishlist, []);

    await student('PUT', '/account/wishlist/26');
    assert.deepEqual((await student('DELETE', '/account/wishlist/26')).data.user.wishlist, []);

    const teacher = openBrowser();
    await teacher('POST', '/account/sign-up', account('teacher', 'wishlist.teacher@gmail.com'));
    assert.equal((await teacher('PUT', '/account/wishlist/26')).status, 403);
});

test('a visitor hears it when the email can not be sent', async () => {
    eduex.isWorking = false;
    const { status } = await openBrowser()('POST', '/account/forgot-password', { email: 'forgot@company.com' });
    eduex.isWorking = true;
    assert.equal(status, 503);
});

test('an email after signing up and after every sign in', async () => {
    const agent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';
    const post = (path, body) =>
        fetch(`${address}/api/account/${path}`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'User-Agent': agent,
                Cookie: 'pp-language=bn',
                'CF-IPCountry': 'BD',
                'CF-IPCity': 'Dhaka',
            },
            body: JSON.stringify(body),
        });
    // The answer does not wait for the email
    const waitFor = async (email, count) => {
        const find = () => eduex.emails.filter((item) => item.email === email);
        for (let i = 0; i < 40 && find().length < count; i += 1) await new Promise((resolve) => setTimeout(resolve, 25));
        return find();
    };

    const student = account('student', 'emails.student@gmail.com');
    assert.equal((await post('sign-up', student)).status, 201);
    const [welcome] = await waitFor(student.email, 1);
    assert.deepEqual([welcome.kind, welcome.name, welcome.language], ['welcome', 'Test student', 'bn']);
    assert.equal(welcome.visit.place, 'Dhaka, Bangladesh');

    assert.equal((await post('sign-in', { login: student.phone, password: 'wrong-password' })).status, 401);
    assert.equal((await post('sign-in', { login: student.phone, password: student.password })).status, 200);
    const emails = await waitFor(student.email, 2);
    assert.equal(emails.length, 2); // none for the wrong password
    assert.equal(emails[1].kind, 'signed-in-student');
    assert.equal(emails[1].visit.place, 'Dhaka, Bangladesh');
    assert.equal(emails[1].visit.device, 'Chrome, Windows');
    assert.equal('course' in emails[1].visit, false);

    const teacher = account('teacher', 'emails.teacher@gmail.com');
    assert.equal((await post('sign-up', teacher)).status, 201);
    const [check] = await waitFor(teacher.email, 1);
    assert.deepEqual([check.kind, check.language, check.minutes], ['verify-email', 'bn', 1440]);
    assert.equal((await post('verify-email', { secret: check.link.split('#')[1] })).status, 200);
    assert.equal((await waitFor(teacher.email, 2))[1].kind, 'welcome-teacher');
    assert.equal((await post('sign-in', { login: teacher.email, password: teacher.password })).status, 200);
    const [, , teacherEmail] = await waitFor(teacher.email, 3);
    assert.deepEqual([teacherEmail.kind, teacherEmail.visit.course], ['signed-in-teacher', 'Graphic Design']);

    // Without the dashboard there is no email, but everybody gets in
    eduex.isWorking = false;
    const { status } = await post('sign-in', { login: student.email, password: student.password });
    eduex.isWorking = true;
    assert.equal(status, 200);
});

test('the office hears about a new order', async () => {
    const student = openBrowser();
    const buyer = account('student', 'orders.student@company.com');
    assert.equal((await student('POST', '/account/sign-up', buyer)).status, 201);
    const course = { courseId: 26, mode: 'online' };
    const { data } = await student('POST', '/orders/coupon', { code: 'NOTHING', items: [course] });
    assert.ok(data.message); // a coupon is no order
    assert.equal(eduex.orders.length, 0);

    const order = { name: buyer.name, phone: buyer.phone, method: 'cash', items: [course] };
    assert.equal((await student('POST', '/orders', { ...order, total: 1 })).status, 409);
    assert.equal(eduex.orders.length, 0); // not saved, no email

    const answer = await student('POST', '/orders', { ...order, total: 700 });
    assert.equal(answer.status, 201, JSON.stringify(answer.data));
    for (let i = 0; i < 40 && eduex.orders.length === 0; i += 1) await new Promise((resolve) => setTimeout(resolve, 25));
    assert.deepEqual(eduex.orders, [
        {
            number: answer.data.order.number,
            name: buyer.name,
            phone: buyer.phone,
            email: buyer.email,
            courses: ['Logo Design (online)'],
            total: 700,
            method: 'cash',
            status: 'pending',
            account: (await mongoose.models.User.findOne({ email: buyer.email })).id,
            courseIds: [26],
            places: [{ courseId: 26, mode: 'online' }],
            language: 'en',
        },
    ]);
});

test('a course with numbered batches is only sold while one is open', async () => {
    const student = openBrowser();
    const buyer = account('student', 'batches.student@company.com');
    assert.equal((await student('POST', '/account/sign-up', buyer)).status, 201);
    const send = (mode, total) =>
        student('POST', '/orders', { name: buyer.name, phone: buyer.phone, method: 'cash', items: [{ courseId: 27, mode, batch: 'WEB-04' }], total });

    const closed = await send('offline', 1800);
    assert.equal(closed.status, 409);
    assert.match(closed.data.message.en, /^Web Design: the admission/);

    const sentBefore = eduex.orders.length;
    const { status, data } = await send('online', 800);
    assert.equal(status, 201, JSON.stringify(data));
    assert.equal(data.order.items[0].batch, 'WEB-05'); // the server chooses, not the browser
    assert.equal((await student('GET', '/orders')).data.orders[0].items[0].batch, 'WEB-05');
    for (let i = 0; i < 40 && eduex.orders.length === sentBefore; i += 1) await new Promise((resolve) => setTimeout(resolve, 25));
    const { courses, places } = eduex.orders.at(-1);
    assert.deepEqual(courses, ['Web Design (online, WEB-05)']);
    assert.deepEqual(places, [{ courseId: 27, mode: 'online', batch: 'WEB-05' }]);
});

test('an order holds its seat before it is confirmed', async () => {
    const batch = content.courses[1].batches[1];
    const send = async (name) => {
        const student = openBrowser();
        const buyer = account('student', `${name}.seat@company.com`);
        assert.equal((await student('POST', '/account/sign-up', buyer)).status, 201);
        const order = { name: buyer.name, phone: buyer.phone, method: 'cash', items: [{ courseId: 27, mode: 'online' }], total: 800 };
        return () => student('POST', '/orders', order);
    };
    const getBatch = async () => (await openBrowser()('GET', '/content')).data.courses.find(({ id }) => id === 27).batches[1];
    const { Order } = mongoose.models;
    const held = (await Order.find({ status: 'pending' })).filter((order) => order.items.some((item) => item.batch === batch.name)).length;
    batch.seatsLeft = held + 1;
    await new Promise((resolve) => setTimeout(resolve, 5100)); // the content of EduEx is kept for 5 seconds
    assert.equal((await getBatch()).seatsLeft, 1);

    // Two students want the last seat at the same moment
    const [first, second] = await Promise.all((await Promise.all([send('first'), send('second')])).map((order) => order()));
    assert.deepEqual([first.status, second.status].sort(), [201, 409]);
    assert.deepEqual([(await getBatch()).status, (await getBatch()).seatsLeft], ['full', 0]);

    const { number } = (first.status === 201 ? first : second).data.order;
    const order = await Order.findOne({ number });
    order.status = 'cancelled';
    await order.save();
    assert.deepEqual([(await getBatch()).status, (await getBatch()).seatsLeft], ['open', 1]);
});

test('the office gets the message of the contact page', async () => {
    const visitor = openBrowser();
    const message = { name: 'Rahim', phone: '01733662435', email: '', subject: 'Admission', message: 'When does it\nstart?' };
    assert.equal((await visitor('POST', '/messages', { ...message, phone: '123' })).status, 400);
    assert.equal((await visitor('POST', '/messages', message)).status, 201);
    for (let i = 0; i < 40 && eduex.messages.length === 0; i += 1) await new Promise((resolve) => setTimeout(resolve, 25));
    assert.deepEqual(eduex.messages, [{ ...message, email: null, language: 'en' }]);

    // It is saved also when the email can not be sent
    eduex.isWorking = false;
    assert.equal((await visitor('POST', '/messages', { ...message, subject: 'Again' })).status, 201);
    eduex.isWorking = true;
    assert.equal(await mongoose.models.Message.countDocuments({ subject: 'Again' }), 1);
});

test('a student the admin added in the dashboard gets an account here and can buy', async () => {
    const add = (email, more, extra) => {
        const user = { role: 'student', name: 'Added', email, phone: null, ...more };
        eduex.added[email] = { password: 'secret-1', answer: { status: 'active', address: 'https://dashboard.test/door', user, ...extra } };
    };
    const signIn = async (browser, login) => (await browser('POST', '/account/sign-in', { login, password: 'secret-1' })).data;

    const emails = ['added.one@gmail.com', 'added.two@gmail.com'];
    for (const email of emails) add(email); // two without a mobile number
    for (const email of emails) {
        const browser = openBrowser();
        const { user, address } = await signIn(browser, email);
        assert.equal(address, undefined);
        assert.deepEqual([user.email, user.role, user.phone], [email, 'student', '']);
        assert.equal((await browser('GET', '/account')).data.user.id, user.id);
        assert.equal((await browser('GET', '/orders/methods')).status, 200);
        assert.equal((await browser('POST', '/account/dashboard')).data.address, `https://dashboard.test/${user.id}`);
        assert.equal(eduex.asked.at(-1).isNew, false);
        assert.equal((await signIn(openBrowser(), email)).user.id, user.id); // no second account
    }

    // The number of somebody else is left out
    const other = account('student', 'has.number@gmail.com');
    await openBrowser()('POST', '/account/sign-up', other);
    add('same.number@gmail.com', { phone: other.phone });
    assert.equal((await signIn(openBrowser(), 'same.number@gmail.com')).user.phone, '');

    // EduEx says no: only the dashboard, as before
    add('taken.there@gmail.com', {}, { isTaken: true });
    assert.deepEqual(await signIn(openBrowser(), 'taken.there@gmail.com'), { user: null, address: 'https://dashboard.test/door' });
    assert.equal(await mongoose.models.User.exists({ email: 'taken.there@gmail.com' }), null);
});

test('a student who is signed in in the dashboard is signed in here too', async () => {
    const come = async (cookie) => {
        const answer = await fetch(`${address}/api/account/from-dashboard`, { method: 'POST', headers: { cookie } });
        return { user: (await answer.json()).user, cookie: answer.headers.get('set-cookie') };
    };
    const passwordHash = await bcrypt.hash('secret-1', 4);
    const user = { name: 'Inside', email: 'inside.one@gmail.com', phone: null, passwordHash };
    eduex.sessions = {
        one: { user },
        taken: { isTaken: true, user: { ...user, email: 'inside.two@gmail.com' } },
        same: { user: { ...user, email: 'student.one@gmail.com' } }, // somebody else has the address here
        broken: { user: { ...user, email: 'inside.three@gmail.com', passwordHash: 'plain' } },
    };

    const [first, again] = await Promise.all([come('edx=one'), come('edx=one')]); // two tabs
    assert.equal(first.user.email, 'inside.one@gmail.com');
    assert.equal(again.user.id, first.user.id);
    assert.match(first.cookie, /^account=/);
    const { data } = await openBrowser()('POST', '/account/sign-in', { login: user.email, password: 'secret-1' });
    assert.equal(data.user.id, first.user.id); // the same password as before

    for (const cookie of ['edx=nobody', 'edx=taken', 'edx=same', 'edx=broken', 'x=1']) {
        assert.deepEqual(await come(cookie), { user: null, cookie: null });
    }
    assert.equal(await mongoose.models.User.exists({ email: 'inside.two@gmail.com' }), null);
});

test('who the admin added in the dashboard signs in here too', async () => {
    const email = 'added.teacher@gmail.com';
    const user = { role: 'teacher', name: 'Added', email, subject: null };
    eduex.added[email] = { password: 'secret-1', answer: { status: 'active', address: 'https://dashboard.test/door', user } };
    const signIn = (login, password) => openBrowser()('POST', '/account/sign-in', { login, password });

    assert.deepEqual((await signIn(email, 'secret-1')).data, { user: null, address: 'https://dashboard.test/door' });
    const hasEmail = () => eduex.emails.some(({ kind, email: to }) => kind === 'signed-in-teacher' && to === email);
    for (let i = 0; i < 40 && !hasEmail(); i += 1) await new Promise((resolve) => setTimeout(resolve, 25));
    assert.ok(hasEmail());
    assert.equal((await signIn(email, 'wrong-1')).status, 401);
    assert.equal((await signIn(email, { $ne: 1 })).status, 401);

    await openBrowser()('POST', '/account/sign-up', account('student', 'both.places@gmail.com'));
    eduex.isWorking = false;
    assert.equal((await signIn('both.places@gmail.com', 'wrong-1')).status, 401);
    assert.equal((await signIn(email, 'secret-1')).status, 503);
    eduex.isWorking = true;
});
