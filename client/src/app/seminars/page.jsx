import { pageInfo, sectionTitle } from '../../server/pageInfo';
import ShownPage from '../../server/ShownPage';
import SeminarsPage from '../../views/SeminarsPage';

export const generateMetadata = pageInfo(sectionTitle('seminarsPage'), 'seminar');

export default function Page() {
    return (
        <ShownPage page="seminar">
            <SeminarsPage />
        </ShownPage>
    );
}
