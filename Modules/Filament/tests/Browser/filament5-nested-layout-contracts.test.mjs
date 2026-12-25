import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test } from 'node:test';

const root = new URL('../../../..', import.meta.url).pathname;
const read = (path) => readFileSync(join(root, path), 'utf8');
const insurance = read('Modules/InCore/app/Filament/Concerns/BuildsInsuranceForms.php');

function chainContaining(source, start, next) {
    const i = source.indexOf(start);
    assert.notEqual(i, -1, `Missing ${start}`);
    const j = source.indexOf(next, i + start.length);
    assert.notEqual(j, -1, `Missing boundary after ${start}`);
    return source.slice(i, j);
}

const namedFields = [
    'customer_details',
    'policy_business_details',
    'policy_basic_details',
    'premium_details',
    'commission_details',
    'policy_evaluation_and_status',
    'payment_details',
];

test('all seven top-level insurance fieldsets occupy full schema width', () => {
    for (const name of namedFields) {
        const start = `Fieldset::make('${name}')`;
        const begin = insurance.indexOf(start);
        assert.notEqual(begin, -1, `Missing ${name}`);
        const rest = insurance.slice(begin);
        const next = rest.search(/\n\s{12}(?:Fieldset|Section)::make\(/);
        const block = next < 0 ? rest : rest.slice(0, next);
        assert.match(block, /->columnSpanFull\(\)/, `${name} must occupy its full parent width`);
    }
});

test('payment fieldset is full width, with at most two columns at wide breakpoints', () => {
    const payment = chainContaining(
        insurance,
        "Fieldset::make('payment_details')",
        "Section::make(__('incore::labels.sections.documents.title'))",
    );
    assert.match(payment, /->columns\(\[\s*'default'\s*=>\s*1,\s*'xl'\s*=>\s*2,\s*\]\)\s*->columnSpanFull\(\)/);
});

test('all three nested premium payment fieldsets occupy their complete parent grid width', () => {
    const payment = chainContaining(
        insurance,
        "Fieldset::make('payment_details')",
        "Section::make(__('incore::labels.sections.documents.title'))",
    );
    for (const name of [
        'received_premium_payment_details_1',
        'received_premium_payment_details_2',
        'final_premium_payment_details',
    ]) {
        const begin = payment.indexOf(`Fieldset::make('${name}')`);
        assert.notEqual(begin, -1);
        const tail = payment.slice(begin);
        const next = tail.slice(1).search(/\n\s{20}Fieldset::make\(/);
        const block = next < 0 ? tail : tail.slice(0, next + 1);
        assert.match(block, /'2xl'\s*=>\s*3/);
        assert.match(block, /->columnSpanFull\(\)/);
    }
});

test('payment receipt uploader stays full width and preserves restrictions', () => {
    const paymentFields = insurance.slice(insurance.indexOf('protected static function getPaymentFields('));
    assert.match(paymentFields, /SpatieMediaLibraryFileUpload::make\("\{\$prefix\}_documents\{\$fieldSuffix\}"\)/);
    assert.match(paymentFields, /->acceptedFileTypes\(/);
    assert.match(paymentFields, /->helperText\([\s\S]*?UploadHelp::for\(\$component\)\)\s*->columnSpanFull\(\)/);
});

test('payment behavior is preserved around responsive changes', () => {
    const payment = chainContaining(
        insurance,
        "Fieldset::make('payment_details')",
        "Section::make(__('incore::labels.sections.documents.title'))",
    );
    assert.match(payment, /PolicyPaymentRules::class/);
    assert.match(payment, /->afterStateUpdated\(/);
    assert.match(payment, /->required\(/);
    assert.match(payment, /->dehydrated\(false\)/);
    assert.match(payment, /MoneyHelpers::subtract\(/);
    assert.match(payment, /getPaymentFields\('final',\s*\$currencySymbol\)/);
});

test('long shared customer and agent forms define grid columns explicitly', () => {
    for (const path of [
        'Modules/InCore/app/Filament/Resources/AgentResource.php',
        'Modules/InCore/app/Filament/Resources/SubAgentResource.php',
        'Modules/InCore/app/Filament/Resources/CustomerResource.php',
    ]) {
        const source = read(path);
        assert.match(source, /Fieldset::make\('(contact_information|personal_information)'\)/);
        assert.match(source, /->columns\(\[\s*'default'\s*=>\s*1,\s*'lg'\s*=>\s*2/);
        assert.match(source, /->columnSpanFull\(\)/);
    }
});

test('nested sections for support tickets fill the available page width', () => {
    const source = read('Modules/Support/app/Filament/Resources/TicketResource.php');
    for (const name of ['ticket_details', 'ticket_content', 'workflow', 'resolution']) {
        assert.match(source, new RegExp(`Fieldset::make\\('${name}'\\)`));
    }
    assert.match(source, /->columns\(1\)\s*->columnSpanFull\(\)/);
});

test('CMS and tenant complex schema components receive full-width spans', () => {
    assert.match(
        read('Modules/CMS/app/Filament/Components/Forms/SectionBuilderForm.php'),
        /Tabs::make\('section_tabs'\)/,
    );
    assert.match(
        read('Modules/Tenant/app/Filament/Central/Resources/TenantResource.php'),
        /Group::make\(\)[\s\S]*?->columns\(1\)/,
    );
    assert.match(
        read('Modules/Tenant/app/Filament/Central/Resources/PlanResource.php'),
        /Tabs::make\('Plan configuration'\)/,
    );
});
