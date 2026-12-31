'use client';

import { useEffect, useState } from 'react';
import { Navigate, useLocation, useNavigate, useSearchParams } from '../router/router';
import { useLanguage } from '../context/LanguageContext';
import { useAccount } from '../context/AccountContext';
import { signedIn, signInPage } from '../content/sections';
import { callApi } from '../services/api';
import { getDescription } from '../utils/places';
import { usePageTitle } from '../hooks/usePageTitle';
import { useToast } from '../hooks/useToast';
import Container from '../components/Container/Container';
import WelcomePanel from '../sections/signIn/WelcomePanel/WelcomePanel';
import SignInTabs from '../sections/signIn/SignInTabs/SignInTabs';
import LoginForm from '../sections/signIn/forms/LoginForm';
import SignUpForm from '../sections/signIn/forms/SignUpForm';
import ForgotPasswordForm from '../sections/signIn/forms/ForgotPasswordForm';
import ResetPasswordForm from '../sections/signIn/forms/ResetPasswordForm';
import VerifyEmail from '../sections/signIn/VerifyEmail/VerifyEmail';
import SignedIn from '../sections/signIn/SignedIn/SignedIn';
import './SignInPage.css';

/* /sign-in                           log in
   /sign-in?mode=signup               open an account
   /sign-in?mode=signup&role=teacher  open an account as a teacher
   /sign-in?mode=forgot               forgot password
   /sign-in?mode=reset#secret         a new password, from the link in the email
   /sign-in?mode=verify#secret        the email address of a new teacher is real: goes to the dashboard
   /sign-in?mode=out                  signed out in the dashboard: here too, then the home page

   After signing in everybody goes to the own dashboard (/dashboard).
   A link with state={{ next: '/checkout' }} goes to that page.
   With wishlist: 3 in the state, course 3 is in the wishlist then: hooks/useWishlist.js */
export default function SignInPage() {
    const { t } = useLanguage();
    const { user, findInDashboard, signIn, signUp, resetPassword, signOut } = useAccount();
    const { state } = useLocation();
    const navigate = useNavigate();
    const [address, setAddress] = useSearchParams();
    const [isLeaving, setIsLeaving] = useState(false); // signed in here just now
    const [toast, showToast] = useToast();
    usePageTitle(signInPage.pageTitle, getDescription('signIn'));

    const mode = address.get('mode') || 'login'; // "login", "signup", "forgot", "reset" or "verify"

    useEffect(() => {
        if (!user && ['login', 'signup'].includes(mode)) findInDashboard();
    }, []);

    useEffect(() => {
        if (mode !== 'out') return;
        signOut()
            .catch(() => {}) // the home page shows who is signed in
            .finally(() => navigate('/', { replace: true }));
    }, []);

    function showMode(newMode) {
        setAddress(newMode === 'login' ? {} : { mode: newMode }, { replace: true, state });
    }

    async function logIn(form) {
        setIsLeaving(true);
        await signIn(form, state?.wishlist);
    }

    async function openAccount(form) {
        setIsLeaving(true);
        await signUp(form, state?.wishlist);
    }

    async function logOut() {
        try {
            setIsLeaving(false);
            await signOut();
            showMode('login');
            showToast(t(signedIn.loggedOut));
        } catch (error) {
            showToast(t(error.text));
        }
    }

    function sendResetLink(email) {
        return callApi('POST', '/account/forgot-password', { email });
    }

    async function choosePassword(password) {
        setIsLeaving(true);
        await resetPassword({ secret: window.location.hash.slice(1), password });
    }

    function showWrongMessage(error) {
        showToast(t(error ? error.text : signInPage.wrongMessage));
    }

    if (user && (isLeaving || state?.next)) {
        // A teacher has no use for the page of a student, such as the checkout
        const next = user.role === 'student' && state?.next;
        return <Navigate to={next || '/dashboard'} replace />;
    }

    if (mode === 'out') return <section className="sign-in-section"></section>;

    const formProps = { onModeChange: showMode, onWrong: showWrongMessage };

    return (
        <section className="sign-in-section">
            <Container>
                <div className="sign-in">
                    <WelcomePanel />

                    <div className="sign-in-main">
                        {user && !['forgot', 'reset', 'verify'].includes(mode) && <SignedIn user={user} message={signedIn.loggedIn} onLogOut={logOut} />}

                        {!user && ['login', 'signup'].includes(mode) && <SignInTabs mode={mode} onModeChange={showMode} />}
                        {!user && mode === 'login' && <LoginForm {...formProps} onLogIn={logIn} />}
                        {!user && mode === 'signup' && (
                            <SignUpForm
                                {...formProps}
                                startRole={address.get('role') === 'teacher' ? 'teacher' : 'student'}
                                onSignUp={openAccount}
                            />
                        )}
                        {/* Also signed in: the button "It was not me" of an email comes here */}
                        {mode === 'forgot' && <ForgotPasswordForm {...formProps} onSend={sendResetLink} />}
                        {mode === 'verify' && <VerifyEmail />}
                        {mode === 'reset' && <ResetPasswordForm {...formProps} onReset={choosePassword} />}
                    </div>
                </div>
            </Container>
            {toast}
        </section>
    );
}
