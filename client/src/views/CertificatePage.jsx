'use client';

import { useEffect, useState } from 'react';
import { useSearchParams } from '../router/router';
import { useLanguage } from '../context/LanguageContext';
import { certificatePage } from '../content/certificatePage';
import { callApi } from '../services/api';
import { usePageTitle } from '../hooks/usePageTitle';
import Button from '../components/Button/Button';
import Container from '../components/Container/Container';
import FormField from '../components/FormField/FormField';
import PageTitle from '../components/PageTitle/PageTitle';
import Section from '../components/Section/Section';
import './CertificatePage.css';

const NUMBER = /^CERT-\d+-[A-Z0-9]+$/;

const cleanNumber = (text) => text.trim().toUpperCase();

/* /verify-certificate?code=CERT-000012-A1B2C3 */
export default function CertificatePage() {
    const { t, language } = useLanguage();
    const [address, setAddress] = useSearchParams();
    const code = cleanNumber(address.get('code') || '');
    const [number, setNumber] = useState(code);
    const [error, setError] = useState(null);
    const [answer, setAnswer] = useState(null); // { code, certificate }: certificate is null when there is none
    usePageTitle(certificatePage.pageTitle, certificatePage.text);

    // Also for the link of a QR code
    useEffect(() => {
        setNumber(code);
        setAnswer(null);
        setError(code && !NUMBER.test(code) ? certificatePage.wrongNumber : null);
        if (!NUMBER.test(code)) return;

        let isOld = false;
        // This address belongs to the dashboard: next.config.mjs
        callApi('GET', `/verify-certificate/${encodeURIComponent(code)}`)
            .then(({ data }) => !isOld && setAnswer({ code, certificate: data }))
            .catch(({ status, text }) => {
                if (isOld) return;
                if (status === 404) setAnswer({ code, certificate: null });
                else setError(text?.en ? text : certificatePage.unknownText);
            });
        return () => {
            isOld = true;
        };
    }, [code]);

    function verify(event) {
        event.preventDefault();
        const newCode = cleanNumber(number);
        if (!NUMBER.test(newCode)) setError(certificatePage.wrongNumber);
        else setAddress({ code: newCode }, { replace: true });
    }

    const isChecking = NUMBER.test(code) && !answer && !error;
    const certificate = answer?.certificate;

    return (
        <Section background="light">
            <Container>
                <PageTitle
                    title={t(certificatePage.title)}
                    highlight={t(certificatePage.titleHighlight)}
                    text={t(certificatePage.text)}
                />
                <div className="certificate-check">
                    <form onSubmit={verify} noValidate>
                        <FormField
                            label={t(certificatePage.number)}
                            icon="fa-solid fa-certificate"
                            placeholder="CERT-000012-A1B2C3"
                            autoComplete="off"
                            maxLength={40}
                            value={number}
                            error={error}
                            onChange={(event) => {
                                setNumber(event.target.value);
                                setError(null);
                            }}
                        />
                        <Button type="submit" iconFirst="fa-solid fa-magnifying-glass">
                            {t(isChecking ? certificatePage.checking : certificatePage.button)}
                        </Button>
                    </form>

                    <div aria-live="polite">
                        {certificate && (
                            <div className="certificate-answer real">
                                <h2>
                                    <i className="fa-solid fa-circle-check"></i> {t(certificatePage.real)}
                                </h2>
                                <dl>
                                    {[
                                        [certificatePage.number, certificate.certificate_number],
                                        [certificatePage.student, certificate.student_name],
                                        [certificatePage.course, certificate.course_title],
                                        [certificatePage.teacher, certificate.instructor_name],
                                        [certificatePage.date, formatDay(certificate, language)],
                                    ].map(([name, value]) => (
                                        <div key={name.en}>
                                            <dt>{t(name)}</dt>
                                            <dd>{value}</dd>
                                        </div>
                                    ))}
                                </dl>
                            </div>
                        )}
                        {answer && !certificate && (
                            <div className="certificate-answer unknown">
                                <h2>
                                    <i className="fa-solid fa-circle-xmark"></i> {t(certificatePage.unknown)}
                                </h2>
                                <p>{t(certificatePage.unknownText)}</p>
                            </div>
                        )}
                    </div>
                </div>
            </Container>
        </Section>
    );
}

function formatDay({ issue_date: day, completion_date: text }, language) {
    if (!day) return text;
    return new Date(day).toLocaleDateString(language === 'bn' ? 'bn-BD' : 'en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'Asia/Dhaka',
    });
}
