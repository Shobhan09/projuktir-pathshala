import { certificatePage } from '../../content/certificatePage';
import { pageInfo } from '../../server/pageInfo';
import CertificatePage from '../../views/CertificatePage';

export const generateMetadata = pageInfo(() => ({ title: certificatePage.pageTitle, description: certificatePage.text }));

export default function Page() {
    return <CertificatePage />;
}
