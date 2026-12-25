import { nextTick, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { isVirtualOwnFleetContractor } from '@/support/ownFleetCatalog.js';
import { isNonResidentRegistrationCountry, normalizedContractorInn } from '@/support/contractorPartyAutofill.js';

export function useOrderWizardCounterpartyModal(deps) {
    const { contractors, ownCompanyOptions, applyContractor } = deps;

    const showCounterpartyModal = ref(false);
    const counterpartyNameInput = ref(null);
    const inlineContractorSaving = ref(false);
    const counterpartyTarget = ref({ kind: 'client', index: null });
    const counterpartyForm = useForm({
        name: '',
        inn: '',
        kpp: '',
        address: '',
        phone: '',
        email: '',
        contact_person: '',
        type: 'customer',
        is_non_resident: false,
        registration_country: 'RU',
    });

    watch(() => counterpartyForm.registration_country, (country) => {
        counterpartyForm.is_non_resident = isNonResidentRegistrationCountry(country, false);
        if (String(country ?? '').toUpperCase() === 'KZ' && counterpartyForm.inn) {
            counterpartyForm.inn = String(counterpartyForm.inn).replace(/\D/g, '');
        }
    });

    async function openCounterpartyModal(options = {}) {
        counterpartyTarget.value = {
            kind: options.kind === 'performer-slot'
                ? 'performer-slot'
                : (options.kind === 'performer' ? 'performer' : 'client'),
            index: options.index ?? null,
        };
        counterpartyForm.type = options.type === 'carrier'
            ? 'carrier'
            : (options.type === 'contractor' ? 'contractor' : 'customer');
        showCounterpartyModal.value = true;

        await nextTick();
        counterpartyNameInput.value?.focus?.();
    }

    function closeCounterpartyModal() {
        showCounterpartyModal.value = false;
        counterpartyTarget.value = { kind: 'client', index: null };
    }

    async function createInlineCounterparty() {
        inlineContractorSaving.value = true;
        counterpartyForm.inn = normalizedContractorInn(counterpartyForm.inn, counterpartyForm.is_non_resident);

        try {
            const response = await fetch(route('orders.contractors.store'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify(counterpartyForm.data()),
            });

            if (!response.ok) {
                throw new Error(`Inline contractor creation failed with status ${response.status}`);
            }

            const payload = await response.json();
            const contractor = payload.contractor;

            contractors.value.unshift(contractor);
            if (contractor.is_own_company && !isVirtualOwnFleetContractor(contractor)) {
                ownCompanyOptions.value.unshift(contractor);
            }

            applyContractor(counterpartyTarget.value, contractor);

            counterpartyForm.reset();
            counterpartyForm.type = 'customer';
            counterpartyForm.registration_country = 'RU';
            counterpartyForm.is_non_resident = false;
            showCounterpartyModal.value = false;
            counterpartyTarget.value = { kind: 'client', index: null };
        } catch (error) {
            console.error(error);
        } finally {
            inlineContractorSaving.value = false;
        }
    }

    return {
        showCounterpartyModal,
        counterpartyNameInput,
        inlineContractorSaving,
        counterpartyTarget,
        counterpartyForm,
        openCounterpartyModal,
        closeCounterpartyModal,
        createInlineCounterparty,
    };
}
