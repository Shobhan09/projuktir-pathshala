import { useEffect, useRef, useState } from 'react';
import { useAccount } from '../../../context/AccountContext';
import { useLanguage } from '../../../context/LanguageContext';
import { dashboardPage } from '../../../content/sections';
import { useNavigate } from '../../../router/router';
import Button from '../../../components/Button/Button';
import '../forms/forms.css';

/* The page of the link in the email to a new teacher. It goes on to the dashboard by itself */
export default function VerifyEmail() {
    const { t } = useLanguage();
    const { user, verifyEmail } = useAccount();
    const navigate = useNavigate();
    const isAsked = useRef(false); // the link works only once
    const [error, setError] = useState(null);
    const { verify } = dashboardPage;

    useEffect(() => {
        if (isAsked.current) return;
        isAsked.current = true;
        verifyEmail(window.location.hash.slice(1))
            .then(() => navigate('/dashboard', { replace: true }))
            // Pressed twice: the dashboard page knows what is next
            .catch((problem) => (user && problem.status === 410 ? navigate('/dashboard', { replace: true }) : setError(problem)));
    }, []);

    const isOld = error?.status === 410;
    return (
        <div className="account-form" role="status">
            <span className="form-badge">
                <i className={error ? 'fa-solid fa-link-slash' : 'fa-solid fa-spinner fa-spin'}></i>
            </span>
            <h1>{t(!error ? verify.checking : isOld ? verify.oldLink : error.text)}</h1>
            {isOld && <p className="account-form-text">{t(verify.oldLinkText)}</p>}
            {isOld && (
                <Button className="form-submit" link="/sign-in">
                    {t(verify.logIn)}
                </Button>
            )}
            {error && !isOld && (
                <Button className="form-submit" onClick={() => window.location.reload()}>
                    {t(dashboardPage.tryAgain)}
                </Button>
            )}
        </div>
    );
}
