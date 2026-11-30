<template>
    <AppPage v-if="currentSite" :title="`Modifica ordine #${props.order.id}`">
<template #back><AppAction :as="Link" :href="route('customer.show', {customer:currentSite.customer_id})"><font-awesome-icon :icon="['fas','arrow-left']" aria-hidden="true" />Torna al cliente</AppAction></template> <!-- SERVE per evitare errori in apertura se VUEX STORE non è in sync-->
      <template #actions><SectionVisibilityActions :disabled="form.processing" @open-all="openAll" @close-all="closeAll" /></template>
      <RegistryForm :form="form" editing :ignored-fields="['post_action']" v-slot="{busy,canSubmit}" @submit="edit('save_exit')">

        <OrderFormSections :form="form" :site="currentSite" :user="user" :cer-list="cerList" :holders="holders" :warehouses="warehouses"
          v-model:requested-at="requestedAtPicker" v-model:expected-withdraw-at="expectedWithdrawAtPicker" v-model:fixed-withdraw-at="fixedWithdrawAtPicker"
          :has-fixed-withdraw-at="hasFixedWithdrawAt" :orari-apertura="orariApertura" @toggle-fixed="toggleFixedWithdraw"
          @register="registerSection" @unregister="unregisterSection" @add-item="addItem" @remove-item="removeItem"
          @add-holder="addHolder(null)" @remove-holder="removeHolder" @change-holder-id="onChangeHolderId" />

        <div class="mt-4 flex flex-wrap justify-end gap-2"><AppAction :as="Link" variant="cancel" :disabled="form.processing" :href="route('customer.show', {customer:currentSite.customer_id})">Annulla</AppAction>
          <AppAction
            type="button"

            :disabled="!canSubmit"
            @click="edit('save_stay')"
           variant="confirm" :busy="form.processing">
            <font-awesome-icon :icon="['fas', 'floppy-disk']" class="text-lg"/>
            Salva
          </AppAction>
          <AppAction type="submit" :disabled="!canSubmit" variant="confirm" :busy="form.processing">
            Salva e torna all’elenco
          </AppAction>
        </div>

        <AuditCollapse
          :audits="props.audits || []"
          :is-admin="Boolean(user?.is_admin)"
          :field-labels="auditFieldLabels"
        />

      </RegistryForm>
    </AppPage>
    </template>

    <script setup>
import {siteOpeningHours} from '@/utils/siteOpeningHours';
import {floorToFiveMinutes} from '@/utils/dateTimeProposal'
import AppPage from '@/Components/UI/AppPage.vue';
import AppAction from '@/Components/UI/AppAction.vue';
import RegistryForm from '@/Components/Registry/RegistryForm.vue';
import SectionVisibilityActions from '@/Components/UI/SectionVisibilityActions.vue';
import OrderFormSections from './Components/OrderFormSections.vue';
import {useDisclosureSections} from '@/Composables/useDisclosureSections';
import {Link} from '@inertiajs/vue3';


    import { computed, watch, ref, watchEffect , onMounted } from 'vue';
    import { createStore, useStore } from 'vuex';
    import { useForm, usePage, router } from '@inertiajs/vue3'
	    import dayjs from 'dayjs';


	import { formatServerDateTime, parseServerDateTime } from '@/utils/serverDateTime';


import AuditCollapse from '@/Components/AuditCollapse.vue';
import { uuid } from '@/utils/uuid';


    const props = defineProps({
        order: Object,
        order_items: Array,
        order_holders: Array,
        site: Object,
        vehicles: Array,
        trailers: Array,
        holders: Array,
        drivers: Array,
        cerList: Array,
        warehouses: Array,
        currentUser: Object,
        audits: Array,
    })

    const page = usePage();
    const user = computed(
      () => page.props.user
    )
    const auditFieldLabels = {
      customer_id: 'Cliente',
      site_id: 'Sede',
      logistics_user_id: 'Operatore Logistica',
      journey_id: 'Viaggio',
      status: 'Stato ordine',
      documents_status: 'Stato documenti',
      requested_at: 'Data richiesta',
      expected_withdraw_at: 'Data presunta ritiro',
      fixed_withdraw_at: 'Data fissa',
      actual_withdraw_at: 'Data ritiro effettiva',
      is_urgent: 'Urgenza',
      cargo_location: 'Posizione carico',
      has_crane: 'Uso gru',
      crane_operator_user_id: 'Operatore gru',
      machinery_time_minutes: 'Tempo macchinario',
      notes: 'Note',
    }
    const goBack = () => {
      window.history.back();
    }

    const store = useStore();
    const currentSite = computed(() => props.site );


    const orariApertura = computed(() => siteOpeningHours(currentSite.value, form.expected_withdraw_at));

    const form = useForm({
	      id: props.order.id,
	      is_urgent: Boolean(props.order.is_urgent),
	      requested_at: formatServerDateTime(parseServerDateTime(props.order.requested_at)) ?? formatServerDateTime(floorToFiveMinutes()),
	      expected_withdraw_at: formatServerDateTime(parseServerDateTime(props.order.expected_withdraw_at)),
          fixed_withdraw_at: formatServerDateTime(parseServerDateTime(props.order.fixed_withdraw_at)),
	      notes: props.order.notes ?? '',
	      post_action: 'save_exit',
	      logistics_user_id: props.order.logistics_user_id ? props.order.logistics_user_id : user ? user.value.id : null, // Fallback to null if user is not defined
      has_adr_consultant: currentSite.value?.has_adr_consultant ?? '',
      customer_id: currentSite.value.customer_id,
      site_id: props.site.id,
      user_id: user ? user.id : null, // Fallback to null if user is not defined
      code: null,
      items: props.order_items.map((item) => ({
        ...item,
        order_item_group_label: item.order_item_group?.label ?? null,
      })),
	      holders: props.order_holders,
	    })

	      const hasFixedWithdrawAt = computed(() => form.fixed_withdraw_at !== null);

		      const normalizeDateOrNull = (value) => {
		        if (!value) return null;

		        const normalized = value instanceof Date ? value : parseServerDateTime(value);

		        return !normalized || Number.isNaN(normalized.getTime())
                  ? null
                  : formatServerDateTime(normalized);
		      };

              const requestedAtPicker = computed({
                get: () => parseServerDateTime(form.requested_at),
                set: (value) => {
                  form.requested_at = normalizeDateOrNull(value);
                },
              });

              const expectedWithdrawAtPicker = computed({
                get: () => parseServerDateTime(form.expected_withdraw_at),
                set: (value) => {
                  form.expected_withdraw_at = normalizeDateOrNull(value);
                  manageExpectedDate();
                },
              });

              const fixedWithdrawAtPicker = computed({
                get: () => parseServerDateTime(form.fixed_withdraw_at),
                set: (value) => {
                  form.fixed_withdraw_at = normalizeDateOrNull(value);
                  syncExpectedWithFixed();
                },
              });

      const syncExpectedWithFixed = () => {
        if (!hasFixedWithdrawAt.value || !form.fixed_withdraw_at) return;

        form.expected_withdraw_at = normalizeDateOrNull(form.fixed_withdraw_at);
        manageExpectedDate();
      };

      const toggleFixedWithdraw = (enabled) => {
        if (!enabled) {
          form.fixed_withdraw_at = null;
          return;
        }

	        form.fixed_withdraw_at = normalizeDateOrNull(form.expected_withdraw_at) ?? formatServerDateTime(floorToFiveMinutes());
	        syncExpectedWithFixed();
	      };

	    // form ITEMS
    const addItem = () => {
      form.items.push({
        id: uuid.v4(),
        cer_code_id: '',
        order_item_group_id: null,
        order_item_group_label: null,
        is_bulk: false,
        holder_id: '',
        holder_quantity: '',
        description: '',
        weight_declared: '',
        warehouse_id: '',
        adr: null,
        adr_hp: null,
        adr_un_code: null,
        is_adr_total: false,
        has_adr_total_exemption: false,
        has_adr_partial_exemption: false
      });
    };

    const updateItem = (index, item) => {
      form.items[index] = item
    };

    const removeItem = (index) => {
      form.items.splice(index, 1);
      updateAdrFieldsVisibility();
    };

    const holderCounter = ref([]); // Use a reactive array to persist data

    const calculateHolders = () => {

      holderCounter.value = [] // svuota l'array

      form.items.forEach((item) => {
        if (item.holder_id && item.holder_quantity) {
          console.log('dentro forEach per ITEMS')
          const existingHolder = holderCounter.value.find(holder => Number(holder.holder_id) === Number(item.holder_id) );
          console.log('existingHolder = ', existingHolder)
          if (existingHolder) {
            existingHolder.filled_holders_count = Number(existingHolder.filled_holders_count) + Number(item.holder_quantity);
          }
          else {
            countHolder(item.holder_id, item.holder_quantity);
          }
        }
      });

      // Algoritmo per rimuovere gli holders modificati o cancellati.
      // Lo tolgo perchè non sa distinguere un holder aggiunto a mano da uno inserito automaticamente
      // eventualmente verificare con la logistica la necessità
      /*
      form.holders.forEach((savedHolder) => {
        const foundInCountHolder = holderCounter.value.find(holder => Number(holder.id) === Number(savedHolder.id) );
        if (!foundInCountHolder) {
          savedHolder.exists = 0
          removeHolder(savedHolder)
        }
      })
      */

      holderCounter.value.forEach((countedHolder) => {
        console.log(countedHolder)
        const existingHolder = form.holders.find(holder => Number(holder.holder_id) === Number(countedHolder.holder_id) );
        if (existingHolder) {
          existingHolder.filled_holders_count = countedHolder.filled_holders_count;
        }
        else{
          addHolder(countedHolder.holder_id, countedHolder.filled_holders_count, countedHolder.empty_holders_count)
        }
      })
    }

// form HOLDERS
    const countHolder = (holder_id, piene, vuote) => {
      holderCounter.value.push({
        holder_id: holder_id? Number(holder_id) : '',
        filled_holders_count: piene? Number(piene) : '',
        empty_holders_count: '',
        total_holders_count: '',
      });
    }

    const addHolder = (holder_id, piene, vuote) => {
      form.holders.push({
        holder_id: holder_id? Number(holder_id) : '',
        filled_holders_count: piene? Number(piene) : '',
        empty_holders_count: vuote? Number(vuote) : '',
        total_holders_count: '',
      });
    };

    const removeHolder = (index) => {
      form.holders.splice(index, 1);
    };

    // Watch the form.holders array for changes
    watch(
      () => form.holders, // Watching the holders array
      (newHolders) => {
        // Calculate totale for each holder when filled_holders_count or empty_holders_count changes
        newHolders.forEach((holder) => {
          const piene = Number(holder.filled_holders_count) || 0; // Convert to number or use 0 if empty
          const vuote = Number(holder.empty_holders_count) || 0;
          holder.totale = piene + vuote; // Calculate totale
        });
      },
      { deep: true } // Ensure deep watching for nested properties
    );


	    onMounted(() => {
	      manageExpectedDate();
	      parseBooleanValues();
	    });

    const parseBooleanValues = () => {
      form.items.forEach((item) => {
        item.adr = item.adr === 1;
        item.is_adr_total = item.is_adr_total === 1;
        item.has_adr_total_exemption = item.has_adr_total_exemption === 1;
        item.has_adr_partial_exemption = item.has_adr_partial_exemption === 1;
      });
    }

    const manageExpectedDate = () => { form.expected_withdraw_at = normalizeDateOrNull(form.expected_withdraw_at); };

    const isBlank = (value) => value === null || value === undefined || `${value}`.trim() === '';
    const isTruthy = (value) => value === true || value === 1 || value === '1';
    const cerById = computed(() => {
      const map = new Map();
      (props.cerList || []).forEach((cer) => map.set(Number(cer.id), cer));
      return map;
    });

    const runOrderPrecheck = () => {
      const errors = {};

      if (!form.expected_withdraw_at) {
        errors.expected_withdraw_at = 'Data presunta ritiro obbligatoria.';
      }

      (form.items || []).forEach((item, index) => {
        const prefix = `items.${index}`;
        const cer = cerById.value.get(Number(item.cer_code_id));
        const isBulk = isTruthy(item.is_bulk);
        const adrActive = isTruthy(item.adr);

        if (isBlank(item.cer_code_id)) {
          errors[`${prefix}.cer_code_id`] = 'CER obbligatorio.';
        }
        if (!isBulk && isBlank(item.holder_id)) {
          errors[`${prefix}.holder_id`] = 'Tipo contenitore obbligatorio se non sfuso.';
        }
        if (isBlank(item.description)) {
          errors[`${prefix}.description`] = 'Descrizione obbligatoria.';
        }
        if (isBlank(item.weight_declared)) {
          errors[`${prefix}.weight_declared`] = 'Peso stimato obbligatorio.';
        }
        if (isBlank(item.warehouse_id)) {
          errors[`${prefix}.warehouse_id`] = 'Magazzino obbligatorio.';
        }
        if (Number(cer?.is_dangerous) === 1 && isBlank(item.adr_hp)) {
          errors[`${prefix}.adr_hp`] = 'HP obbligatorio per CER pericoloso.';
        }
        if (adrActive) {
          if (isBlank(item.adr_un_code)) {
            errors[`${prefix}.adr_un_code`] = 'Codice UN obbligatorio quando ADR è attivo.';
          }
          const hasAdrFlag = isTruthy(item.is_adr_total)
            || isTruthy(item.has_adr_total_exemption)
            || isTruthy(item.has_adr_partial_exemption);
          if (!hasAdrFlag) {
            errors[`${prefix}.adr`] = 'Se ADR è attivo, seleziona almeno una modalità ADR.';
          }
        }
      });

      if (Object.keys(errors).length > 0) {
        openAll();
        form.setError(errors);
        const firstError = Object.values(errors)[0] ?? "Verifica i campi obbligatori dell'ordine.";
        if (store?.dispatch) {
          store.dispatch('flash/queueMessage', { type: 'error', text: firstError });
        } else {
          window.alert(firstError);
        }
        return false;
      }
      return true;
    };

    const {registerSection, unregisterSection, openAll, closeAll} = useDisclosureSections();
    watch(user, (newUser) => {
      if (newUser) {
        form.user_id = newUser.id;
        form.logistics_user_id = newUser.id;
      }
    }, { immediate: true });

	    const edit = (postAction = 'save_exit') => {
      if (form.processing) return;
      form.clearErrors();
      // Ensure filled_holders_count and empty_holders_count is set to 0 if empty
      form.holders.forEach(holder => {
        if (holder.filled_holders_count === "") {
          holder.filled_holders_count = 0;
        }
        if (holder.empty_holders_count === "") {
          holder.empty_holders_count = 0;
        }
	      });
	      // Before submitting, format the date correctly
		      form.requested_at = normalizeDateOrNull(form.requested_at);
		      form.expected_withdraw_at = normalizeDateOrNull(form.expected_withdraw_at);
	          form.fixed_withdraw_at = normalizeDateOrNull(form.fixed_withdraw_at);
		      form.post_action = postAction;

          if (!runOrderPrecheck()) {
            return;
          }

		      form.put(route('order.update', {order: props.order.id }));
		    }
    </script>
