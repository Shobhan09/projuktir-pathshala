'use client';

import { useEffect, useState } from 'react';
import { useLanguage } from '../context/LanguageContext';
import { useAccount } from '../context/AccountContext';
import { dashboardPage } from '../content/sections';
import { usePageTitle } from '../hooks/usePageTitle';
import { useSearchParams } from '../router/router';
import { callApi } from '../services/api';
import Button from '../components/Button/Button';
import ButtonRow from '../components/Button/ButtonRow';
import Container from '../components/Container/Container';
import EmptyMessage from '../components/EmptyMessage/EmptyMessage';
import Section from '../components/Section/Section';
import CheckEmail from '../sections/dashboard/CheckEmail/CheckEmail';
import TeacherStatus from '../sections/dashboard/TeacherStatus/TeacherStatus';

const LOOK_AGAIN = 30 * 1000;

/* /dashboard goes on to the dashboard in EduEx, signed in: the one of a student or the one of a teacher.
   /dashboard?page=settings opens that page there. A new teacher waits here until the link in our email is opened, and goes on by itself. */
export default function DashboardPage() {
    const { t } = useLanguage();
    const { user } = useAccount();
    const [address] = useSearchParams();
    const [answer, setAnswer] = useState(null); // null: still asking
    const [error, setError] = useState(null);
    const isWaiting = ['pending', 'unverified'].includes(answer?.status);
    usePageTitle(dashboardPage.pageTitle);

    async function open() {
        setError(null);
        try {
            const newAnswer = await callApi('POST', '/account/dashboard', { page: address.get('page') });
            if (newAnswer.address) window.location.replace(newAnswer.address);
            else if (newAnswer.status === 'active') setError(dashboardPage.problem);
            else setAnswer(newAnswer);
        } catch (problem) {
            setError(problem.fields?.email || problem.text);
        }
    }

    useEffect(() => {
        open();
    }, []);

    useEffect(() => {
        if (!isWaiting) return undefined;

        const look = () => document.visibilityState === 'visible' && open();
        const timer = setInterval(look, LOOK_AGAIN);
        document.addEventListener('visibilitychange', look);
        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', look);
        };
    }, [isWaiting]);

    return (
        <Section background="light" height="60vh">
            <Container>
                {answer?.status === 'unverified' && <CheckEmail />}
                {answer && answer.status !== 'unverified' && <TeacherStatus answer={answer} />}
                {!answer && !error && (
                    <p className="dashboard-opening" role="status">
                        {t(dashboardPage.opening)}
                    </p>
                )}
                {!answer && error && (
                    <EmptyMessage icon="fa-solid fa-plug-circle-xmark" title={t(error)}>
                        <ButtonRow>
                            <Button onClick={open}>{t(dashboardPage.tryAgain)}</Button>
                            {user.role === 'student' && (
                                <Button link="/orders" color="outline">
                                    {t(dashboardPage.myCourses)}
                                </Button>
                            )}
                        </ButtonRow>
                    </EmptyMessage>
                )}
            </Container>
        </Section>
    );
}
