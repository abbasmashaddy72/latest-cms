document.addEventListener('alpine:init', () => {
    Alpine.data('commissionComparison', ({ wire, vehicleMakes = [], labels = {}, messages = {} }) => ({
        wire,
        vehicleMakes,
        labels,
        messages,
        catalogue: { policyTypes: [], motorTypes: [], fuelTypes: [], capacities: [] },
        catalogueLoaded: false,
        product: '',
        schema: { context: [], required: [] },
        values: {},
        result: null,
        submittedPremium: null,
        busy: false,
        loadingSchema: false,
        error: '',
        notice: '',
        fieldErrors: {},
        search: '',
        insurer: 'ALL',
        status: 'ALL',
        sort: 'payout_desc',
        matchedOnly: false,
        dynamicFields: [],
        schemaSequence: 0,
        criteriaSequence: 0,

        init() {
            const date = new Date();
            date.setMinutes(date.getMinutes() - date.getTimezoneOffset());
            this.values.policy_date = date.toISOString().slice(0, 10);
            return this.loadCatalogue();
        },

        async loadCatalogue() {
            this.loadingSchema = true;
            this.error = '';
            try {
                this.catalogue = await this.request('loadCommissionCatalogue');
                this.catalogueLoaded = true;
            } catch (error) {
                this.error = this.getErrorMessage(error);
            } finally {
                this.loadingSchema = false;
            }
        },

        async loadSchema() {
            const sequence = ++this.schemaSequence;
            this.criteriaChanged();
            this.dynamicFields = [];
            delete this.values.capacity_value;
            delete this.values.capacity_id;
            delete this.values.vehicle_age;
            Object.keys(this.values)
                .filter((key) => key.startsWith('additional_fields.'))
                .forEach((key) => delete this.values[key]);
            this.schema = { context: [], required: [] };
            const motorId = Number(this.values.motor_type_id);
            if (!motorId) {
                this.loadingSchema = false;
                this.product = '';
                return;
            }
            this.product = this.catalogue.motorTypes.find((motor) => motor.id === motorId)?.product || '';
            this.loadingSchema = true;
            this.error = '';
            try {
                const config = await this.request(
                    'loadCommissionForm',
                    motorId,
                    Number(this.values.fuel_type_id) || null,
                );
                if (sequence !== this.schemaSequence) return;
                this.schema = this.schemaFromConfig(config);
            } catch (error) {
                if (sequence === this.schemaSequence) this.error = this.getErrorMessage(error);
            } finally {
                if (sequence === this.schemaSequence) this.loadingSchema = false;
            }
        },

        schemaFromConfig(config) {
            const definitions = {
                policy_date: this.definition('policy_date', 'date', true),
                rto: this.definition('rto', 'text', true),
                vehicle_make: { ...this.definition('vehicle_make', 'select', true), options: this.vehicleMakes },
                capacity_value: {
                    ...this.definition('capacity_value', 'number', config.capacityRequired),
                    label: `${this.label('capacity_value')} (${config.capacityDimension})`,
                    min: 0,
                },
                vehicle_age: { ...this.definition('vehicle_age', 'integer', config.vehicleAgeRequired), min: 0 },
                capacity_id: {
                    ...this.definition('capacity_id', 'integer', false),
                    options: config.capacityOptions.map((option) => ({ value: option.id, label: option.label })),
                },
            };
            const fields = new Set([
                'policy_date',
                'rto',
                'vehicle_make',
                ...(config.fields || []).map((field) => field.field),
            ]);
            const inputs = [...fields]
                .filter((field) => definitions[field] && (field !== 'capacity_value' || config.capacityRequired))
                .map((field) => definitions[field]);
            return {
                context: inputs.filter((field) => !field.required),
                required: inputs.filter((field) => field.required),
            };
        },

        definition(field, type = 'text', required = false) {
            return { field, type, required, label: this.label(field) };
        },

        label(field) {
            return this.labels[field] || field.replaceAll('_', ' ');
        },

        get optionalFields() {
            return [
                'ncb',
                'model',
                'vehicle_use',
                'seating_capacity',
                'school_ownership',
                'premium.gwp',
                'premium.odPremium',
                'premium.tpPremium',
                'premium.netPremium',
                'premium.grossPremium',
                'business_metrics.monthlyGwp',
                'business_metrics.nop',
            ].map((field) =>
                this.definition(
                    field,
                    field === 'school_ownership'
                        ? 'boolean'
                        : ['model', 'vehicle_use'].includes(field)
                          ? 'text'
                          : ['seating_capacity', 'business_metrics.nop'].includes(field)
                            ? 'integer'
                            : 'number',
                ),
            );
        },

        criteriaChanged(event = null) {
            if (event && !this.dynamicFields.some((item) => item.field === event.target?.dataset?.comparisonField)) {
                this.dynamicFields.forEach((item) => delete this.values[item.field]);
                this.dynamicFields = [];
            }
            this.criteriaSequence++;
            this.result = null;
            this.submittedPremium = null;
            this.notice = '';
            this.fieldErrors = {};
        },

        async compare() {
            return this.runComparison(false);
        },

        async validateCriteria() {
            return this.runComparison(true);
        },

        async runComparison(validationOnly) {
            if (this.busy || this.loadingSchema) return;
            if (this.getMissingBaseFields().length) {
                this.error = this.messages.invalid;
                return;
            }
            const sequence = this.criteriaSequence;
            this.busy = true;
            this.error = '';
            this.notice = '';
            this.result = null;
            this.fieldErrors = {};
            try {
                const payload = this.buildPayload();
                const response = await this.request(
                    validationOnly ? 'validateCommissionCriteria' : 'compareCommission',
                    payload,
                );
                if (sequence !== this.criteriaSequence) return;
                if (validationOnly) {
                    this.notice = this.messages.validated;
                    return;
                }
                this.result = response;
                this.submittedPremium = payload.premium || null;
                this.buildDynamicFields();
                this.search = '';
                this.insurer = 'ALL';
                this.status = 'ALL';
                this.sort = 'payout_desc';
                this.matchedOnly = false;
            } catch (error) {
                if (sequence === this.criteriaSequence) this.error = this.getErrorMessage(error);
            } finally {
                this.busy = false;
            }
        },

        getAllDefinitions() {
            const definitions = Object.create(null);
            for (const field of [
                this.definition('policy_type_id', 'integer', true),
                this.definition('motor_type_id', 'integer', true),
                this.definition('fuel_type_id', 'integer', true),
                ...(this.schema.context || []),
                ...(this.schema.required || []),
                ...this.optionalFields,
                ...this.dynamicFields.map((item) => item.definition),
            ]) {
                if (this.safeField(field.field)) definitions[field.field] = field;
            }
            return definitions;
        },

        getMissingBaseFields() {
            return Object.values(this.getAllDefinitions()).filter(
                (field) =>
                    field.required &&
                    (this.values[field.field] === undefined ||
                        this.values[field.field] === null ||
                        String(this.values[field.field]).trim() === ''),
            );
        },

        buildPayload() {
            const payload = {};
            for (const [field, definition] of Object.entries(this.getAllDefinitions())) {
                const raw = this.values[field];
                if (raw === null || raw === undefined || raw === '') continue;
                const value = this.convertValue(raw, definition.type);
                if (value === undefined) throw { comparison: true, message: this.messages.invalid };
                this.setPath(payload, field, value);
            }
            return payload;
        },

        convertValue(value, type) {
            if (type === 'number' || type === 'integer') {
                const number = Number(value);
                return Number.isFinite(number) && (type !== 'integer' || Number.isInteger(number)) ? number : undefined;
            }
            if (type === 'boolean') return value === true || value === 'true';
            return value;
        },

        safeField(field) {
            return (
                typeof field === 'string' &&
                /^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*$/.test(field) &&
                !field.split('.').some((part) => ['__proto__', 'prototype', 'constructor'].includes(part))
            );
        },

        setPath(target, field, value) {
            if (!this.safeField(field)) return;
            const parts = field.split('.');
            const last = parts.pop();
            let current = target;
            for (const part of parts) current = current[part] ||= {};
            current[last] = value;
        },

        async request(method, ...args) {
            const response = await this.wire[method](...args);
            if (!response || response.success !== true) {
                this.fieldErrors = response?.errors || {};
                throw { comparison: true, message: response?.message || this.messages.unavailable };
            }
            return response.data;
        },

        getErrorMessage(error) {
            return error?.comparison ? error.message : this.messages.unavailable;
        },

        buildDynamicFields() {
            const fields = new Map();
            for (const row of this.result?.results || []) {
                if (row.status !== 'NEEDS_INPUT') continue;
                for (const field of row.missingFields || []) {
                    if (!this.safeField(field.field)) continue;
                    const item = fields.get(field.field) || {
                        field: field.field,
                        definition: field,
                        companies: new Set(),
                    };
                    item.companies.add(row.companyName || row.companyCode);
                    fields.set(field.field, item);
                }
            }
            this.dynamicFields = [...fields.values()].map((item) => ({ ...item, companies: [...item.companies] }));
        },

        get rows() {
            const query = this.search.trim().toLowerCase();
            const rows = (this.result?.results || []).filter(
                (row) =>
                    (!query ||
                        [row.companyName, row.companyCode, row.status, row.ruleCode]
                            .filter(Boolean)
                            .join(' ')
                            .toLowerCase()
                            .includes(query)) &&
                    (this.insurer === 'ALL' || row.companyCode === this.insurer) &&
                    (this.status === 'ALL' || row.status === this.status) &&
                    (!this.matchedOnly || row.status === 'MATCHED'),
            );
            const numeric = (value) => typeof value === 'number' && Number.isFinite(value);
            const category = (row) => (numeric(row.commissionAmount) ? 0 : numeric(row.percentage) ? 1 : 2);
            return rows.sort((a, b) => {
                if (this.sort === 'insurer')
                    return String(a.companyName || a.companyCode).localeCompare(String(b.companyName || b.companyCode));
                const group = category(a) - category(b);
                if (group) return group;
                const score = (row) =>
                    category(row) === 0 ? row.commissionAmount : category(row) === 1 ? row.percentage : 0;
                return (this.sort === 'payout_asc' ? 1 : -1) * (score(a) - score(b));
            });
        },

        get statusOptions() {
            return [...new Set((this.result?.results || []).map((row) => row.status).filter(Boolean))];
        },
        get insurerOptions() {
            return [...new Set((this.result?.results || []).map((row) => row.companyCode).filter(Boolean))];
        },

        statusLabel(status) {
            const labels = {
                MATCHED: 'Matched',
                NEEDS_INPUT: 'More input required',
                NO_MATCH: 'Not matched',
                NO_RULES: 'Not applicable',
                NO_GRID: 'No active grid',
                NO_RTO_MAPPING: 'RTO mapping unavailable',
                DECLINE: 'Decline',
                NO_BUSINESS: 'No business',
                IRDA: 'IRDA',
                COUNCIL_CALL: 'Council call',
                MANUAL_REVIEW: 'Manual review',
            };

            return labels[status] || status || '-';
        },

        statusClasses(status) {
            if (['DECLINE', 'NO_BUSINESS', 'FAILED', 'Missing'].includes(status)) {
                return 'bg-danger-100 text-danger-700 dark:bg-danger-500/10 dark:text-danger-400';
            }

            if (
                ['REPLACE', 'MANUAL_REVIEW', 'COUNCIL_CALL', 'NEEDS_INPUT', 'REVIEW_REQUIRED', 'VALIDATING'].includes(
                    status,
                )
            ) {
                return 'bg-warning-100 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400';
            }

            if (status === 'MATCHED')
                return 'bg-success-100 text-success-700 dark:bg-success-500/10 dark:text-success-400';
            return 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300';
        },

        formatCurrency(value) {
            return Number(value).toLocaleString('en-IN');
        },

        formatBestPayout(payout) {
            if (!payout) {
                return '-';
            }

            if (typeof payout.commissionAmount === 'number') {
                return `₹${this.formatCurrency(payout.commissionAmount)}`;
            }

            if (typeof payout.percentage === 'number') {
                return `${payout.percentage}%`;
            }

            return payout.percentageDisplay || '-';
        },

        handleResultAction(action, result) {
            this.$dispatch('commission-comparison-action', { action, result });
        },
    }));
});
