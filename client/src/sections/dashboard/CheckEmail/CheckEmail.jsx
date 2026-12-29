import { useState } from 'react';
import { useAccount } from '../../../context/AccountContext';
import { useLanguage } from '../../../context/LanguageContext';
import { dashboardPage, signInPage } from '../../../content/sections';
import { useForm } from '../../../hooks/useForm';
import { useToast } from '../../../hooks/useToast';
import { isRealEmail } from '../../../utils/validation';
import Button from '../../../components/Button/Button';
import FormField from '../../../components/FormField/FormField';
import '../TeacherStatus/TeacherStatus.css';

const rules = {
    email: (value) => {
        if (!value.trim()) return signInPage.errors.empty;
        return isRealEmail(value) ? null : signInPage.errors.email;
    },
};

/* A new teacher has not opened the link in our email yet */
export default function CheckEmail() {
    const { t } = useLanguage();
    const { user, sendVerifyEmail } = useAccount();
    const [isChanging, setIsChanging] = useState(false); // the address was wrong
    const [isSending, setIsSending] = useState(false);
    const [toast, showToast] = useToast();
    const form = useForm({ email: '' }, rules);
    const { verify } = dashboardPage;
    const [before, after] = t(verify.text).split('{email}');

    async function send(email) {
        if (isSending) return;
        setIsSending(true);
        try {
            await sendVerifyEmail(email);
            setIsChanging(false);
            showToast(t(verify.sent));
        } finally {
            setIsSending(false);
        }
    }

    const icon = isSending ? 'fa-solid fa-spinner fa-spin' : 'fa-solid fa-paper-plane';

    function showWrong(error) {
        if (error) showToast(t(error.text));
    }

    return (
        <div className="teacher-status">
            <i className="fa-solid fa-envelope-circle-check is-good"></i>
            <h1>{t(verify.title)}</h1>
            <p>
                {before}
                <b>{user.email}</b>
                {after}
            </p>
            <p className="teacher-hint">{t(verify.hint)}</p>

            {isChanging ? (
                <form
                    className="teacher-email"
                    onSubmit={form.handleSubmit(({ email }) => send(email.trim()), showWrong)}
                    noValidate
                >
                    <FormField
                        label={t(verify.email)}
                        icon="fa-regular fa-envelope"
                        type="email"
                        placeholder="you@example.com"
                        autoComplete="email"
                        {...form.field('email')}
                    />
                    <Button type="submit" icon={icon}>
                        {t(verify.change)}
                    </Button>
                </form>
            ) : (
                <>
                    <Button onClick={() => send(user.email).catch(showWrong)} icon={icon}>
                        {t(verify.sendAgain)}
                    </Button>
                    <button type="button" className="teacher-link" onClick={() => setIsChanging(true)}>
                        {t(verify.wrongEmail)}
                    </button>
                </>
            )}
            {toast}
        </div>
    );
}
