import { config } from '../config/env.js';
import { messages } from '../constants/messages.js';
import { User } from '../models/User.js';
import { ApiError } from '../utils/ApiError.js';
import { checkForm, email, oneOf, phone, realEmail, realPhone, text } from '../utils/checkForm.js';
import { askDashboard, hasDashboard, openDashboard } from '../utils/dashboard.js';
import { confirmEmail, sendEmailCheck } from '../utils/emailCheck.js';
import { readLanguage, sendSignedIn, sendWelcome } from '../utils/emails.js';
import { checkPassword, hashPassword, isPasswordCorrect } from '../utils/password.js';
import { changePassword, sendResetLink } from '../utils/passwordReset.js';
import { endSession, findSignedInUser, startSession } from '../utils/session.js';

/* GET /api/account: who is signed in. user is null when nobody is */
export async function getAccount(request, response) {
    const user = await findSignedInUser(request);
    response.json({ user: user && user.toPublic() });
}

/* GET /api/account/photo: { photo }, the address of the picture in the dashboard, or null. The header asks for it
   after the page is there, so a slow dashboard keeps nobody waiting */
export async function getPhoto(request, response) {
    const { user } = request;
    response.set('Cache-Control', 'no-store');
    if (!hasDashboard || user.role === 'admin') return response.json({ photo: null });
    const { photo } = await askDashboard(`/api/site/accounts/${user.id}/photo`, {});
    response.json({ photo: photo ?? null });
}

/* POST /api/account/sign-up */
export async function signUp(request, response) {
    const { role } = checkForm(request.body, { role: oneOf(['student', 'teacher']) });
    const isTeacher = role === 'teacher';

    const form = checkForm(request.body, {
        name: text(3, 60),
        email: realEmail,
        phone: realPhone,
        ...(isTeacher && { subject: text(1, 40), experience: text(1, 40) }),
    });

    const passwordError = checkPassword(request.body.password);
    if (passwordError) {
        throw new ApiError(400, messages.wrongFields, { password: passwordError });
    }

    await checkNotUsed(form);

    const user = await saveUser({
        ...form,
        role,
        status: isTeacher ? 'pending' : 'active',
        mustVerifyEmail: isTeacher && hasDashboard, // EduEx sends the emails
        passwordHash: await hashPassword(request.body.password),
    });

    if (hasDashboard) await addToDashboard(user);

    startSession(response, user, true);
    if (user.mustVerifyEmail) {
        // The page after this one has a button to send it again
        sendEmailCheck(user, readLanguage(request)).catch((error) => console.error('The link was not sent:', error.message));
    } else {
        sendWelcome(request, user);
    }
    response.status(201).json({ user: user.toPublic() });
}

/* POST /api/account/sign-in  { login: email or phone, password, isRemembered }
   Gives { user }, or { user: null, address } for who only has an account in EduEx: the browser goes there */
export async function signIn(request, response) {
    const login = String(request.body?.login ?? '').trim();
    const field = login.includes('@') ? 'email' : 'phone';
    const { value } = field === 'email' ? email(login) : phone(login);

    const user = value ? await User.findOne({ [field]: value }).select('+passwordHash') : null;
    const isCorrect = await isPasswordCorrect(request.body?.password, user?.passwordHash);

    if (!isCorrect) {
        const address = field === 'email' && value && (await signInToDashboard(request, value, user));
        if (address) return response.set('Cache-Control', 'no-store').json({ user: null, address });
        throw new ApiError(401, messages.wrongLogin, { password: messages.wrongLogin });
    }

    startSession(response, user, request.body.isRemembered === true);
    if (!user.mustVerifyEmail) sendSignedIn(request, user);
    response.json({ user: user.toPublic() });
}

/* POST /api/account/forgot-password  { email }: sends a link to choose a new password.
   The answer is the same without such an account */
export async function forgotPassword(request, response) {
    const form = checkForm(request.body, { email: realEmail });
    await sendResetLink(form.email, readLanguage(request));
    response.json({});
}

/* POST /api/account/reset-password  { secret, password }: secret is the end of the link in the email */
export async function resetPassword(request, response) {
    const passwordError = checkPassword(request.body?.password);
    if (passwordError) throw new ApiError(400, messages.wrongFields, { password: passwordError });

    const user = await changePassword(request.body.secret, request.body.password);
    if (!user) throw new ApiError(410, messages.oldLink);

    startSession(response, user, false);
    sendSignedIn(request, user);
    response.json({ user: user.toPublic() });
}

/* POST /api/account/verify-email  { secret }: the end of the link in the email to a new teacher. Signs in too */
export async function verifyEmail(request, response) {
    const user = await confirmEmail(request.body?.secret);
    if (!user) throw new ApiError(410, messages.oldLink);

    startSession(response, user, false);
    sendWelcome(request, user);
    response.json({ user: user.toPublic() });
}

/* POST /api/account/verify-email/send  { email }: sends a new link. Another email address takes the place of the
   first one: somebody who made a mistake would never get the link */
export async function askVerifyEmail(request, response) {
    const { user } = request;
    if (!user.mustVerifyEmail) return response.json({ user: user.toPublic() });

    const form = checkForm(request.body, { email: realEmail });
    if (form.email !== user.email) {
        if (await User.exists({ email: form.email })) {
            throw new ApiError(409, messages.wrongFields, { email: messages.emailUsed });
        }
        user.email = form.email;
        await openDashboard(user); // 409 when somebody has it there. Saves the user
    }
    await sendEmailCheck(user, readLanguage(request));
    response.json({ user: user.toPublic() });
}

/* POST /api/account/sign-out */
export function signOut(request, response) {
    endSession(response);
    response.json({ user: null });
}

/* POST /api/account/dashboard: { status, reason, address }, see utils/dashboard.js.
   The visitor goes to the address and is signed in there */
export async function getDashboard(request, response) {
    const { user } = request;
    response.set('Cache-Control', 'no-store');

    if (user.role === 'admin' && hasDashboard) {
        return response.json({ status: 'active', reason: '', address: `${config.eduexUrl}/ppi-admin` });
    }
    if (user.mustVerifyEmail) return response.json({ status: 'unverified', reason: '', address: null });
    if (user.role === 'admin' || !hasDashboard) {
        return response.json({ status: user.status, reason: '', address: null });
    }
    response.json(await openDashboard(user, request.body?.page));
}

/* The admin adds teachers and students in EduEx too. They have no account here, so EduEx checks the password.
   Gives the address that signs them in there, or null when the password is wrong there too */
async function signInToDashboard(request, address, user) {
    const password = request.body?.password;
    if (!hasDashboard || typeof password !== 'string' || !password || password.length > 255) return null;

    let answer;
    try {
        answer = await askDashboard('/api/site/sign-in', { email: address, password });
    } catch (error) {
        if (user) return null; // has an account here, and that password is wrong
        throw error;
    }
    if (answer.status === 'active') sendSignedIn(request, answer.user);
    return answer.address ?? null;
}

/* The admin sees the new student, or the application of the teacher, in EduEx. When EduEx does not answer, the
   account is there and EduEx gets it when the visitor opens /dashboard */
async function addToDashboard(user) {
    try {
        await openDashboard(user);
    } catch (error) {
        if (error.status === 503) return;
        await user.deleteOne(); // the email is used in EduEx: choose another one
        throw error;
    }
}

/* One email and one phone number can have only one account */
async function checkNotUsed(form) {
    const [sameEmail, samePhone] = await Promise.all([
        User.exists({ email: form.email }),
        User.exists({ phone: form.phone }),
    ]);
    const errors = {
        ...(sameEmail && { email: messages.emailUsed }),
        ...(samePhone && { phone: messages.phoneUsed }),
    };

    if (sameEmail || samePhone) {
        throw new ApiError(409, messages.wrongFields, errors);
    }
}

/* Two people can send the same email at the same moment: then the database says no */
async function saveUser(fields) {
    try {
        return await User.create(fields);
    } catch (error) {
        if (error.code !== 11000) throw error;

        const field = Object.keys(error.keyPattern)[0];
        throw new ApiError(409, messages.wrongFields, { [field]: messages[`${field}Used`] });
    }
}
