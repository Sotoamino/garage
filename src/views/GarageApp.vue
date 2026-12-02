<script setup>
import { computed, onMounted, ref } from 'vue'

const vehicles = ref([])
const loading = ref(true)
const saving = ref(false)
const archivingId = ref(null)
const editingId = ref(null)
const error = ref('')
const notice = ref('')
const name = ref('')
const registration = ref('')
const year = ref('')
const search = ref('')
const editName = ref('')
const editRegistration = ref('')
const editYear = ref('')

const endpoint = () => OC.generateUrl('/ocs/v2.php/apps/garage/api/v1/vehicles?format=json')
const vehicleCount = computed(() => vehicles.value.length)
const filteredVehicles = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('fr')
  if (!term) return vehicles.value
  return vehicles.value.filter((vehicle) => [
    vehicle.name,
    vehicle.registration,
    vehicle.year,
  ].some((value) => String(value ?? '').toLocaleLowerCase('fr').includes(term)))
})

async function apiRequest(path = '', options = {}) {
  const response = await fetch(endpoint() + path, {
    ...options,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'OCS-APIRequest': 'true',
      ...options.headers,
    },
  })

  const raw = await response.text()
  let payload = null
  if (raw.trim() !== '') {
    try {
      payload = JSON.parse(raw)
    } catch {
      throw new Error('Le serveur a renvoyé une réponse illisible.')
    }
  }

  const meta = payload?.ocs?.meta
  const ocsStatus = Number(meta?.statuscode ?? 0)
  if (!response.ok || ocsStatus >= 400 || meta?.status === 'failure') {
    throw new Error(
      payload?.ocs?.data?.message
      || payload?.message
      || meta?.message
      || 'Erreur HTTP ' + response.status
    )
  }

  return payload?.ocs?.data ?? payload?.data ?? payload
}

async function loadVehicles() {
  loading.value = true
  error.value = ''
  try {
    const data = await apiRequest()
    if (!Array.isArray(data)) {
      throw new Error('La réponse du serveur ne contient pas une liste de véhicules.')
    }
    vehicles.value = data
  } catch (exception) {
    error.value = exception.message || 'Impossible de charger les véhicules.'
  } finally {
    loading.value = false
  }
}

async function createVehicle() {
  if (!name.value.trim()) return

  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    await apiRequest('', {
      method: 'POST',
      body: JSON.stringify({
        name: name.value.trim(),
        registration: registration.value.trim() || null,
        year: year.value ? Number(year.value) : null,
      }),
    })

    name.value = ''
    registration.value = ''
    year.value = ''
    await loadVehicles()
    if (!error.value) notice.value = 'Véhicule ajouté à votre garage.'
  } catch (exception) {
    error.value = exception.message || 'Impossible d’enregistrer le véhicule.'
  } finally {
    saving.value = false
  }
}

function startEdit(vehicle) {
  editingId.value = vehicle.id
  editName.value = vehicle.name ?? ''
  editRegistration.value = vehicle.registration ?? ''
  editYear.value = vehicle.year ?? ''
  error.value = ''
  notice.value = ''
}

function cancelEdit() {
  editingId.value = null
  editName.value = ''
  editRegistration.value = ''
  editYear.value = ''
}

async function saveEdit(vehicle) {
  if (!editName.value.trim()) {
    error.value = 'Le nom du véhicule est obligatoire.'
    return
  }

  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    await apiRequest('/' + vehicle.id, {
      method: 'PUT',
      body: JSON.stringify({
        name: editName.value.trim(),
        registration: editRegistration.value.trim() || null,
        year: editYear.value ? Number(editYear.value) : null,
      }),
    })
    cancelEdit()
    await loadVehicles()
    if (!error.value) notice.value = 'Les informations du véhicule ont été mises à jour.'
  } catch (exception) {
    error.value = exception.message || 'Impossible de modifier le véhicule.'
  } finally {
    saving.value = false
  }
}

async function archiveVehicle(vehicle) {
  if (!window.confirm('Archiver ' + vehicle.name + ' ?\nLe véhicule ne sera plus affiché dans votre garage actif.')) return

  error.value = ''
  notice.value = ''
  archivingId.value = vehicle.id
  try {
    await apiRequest('/' + vehicle.id, { method: 'DELETE' })
    vehicles.value = vehicles.value.filter((item) => String(item.id) !== String(vehicle.id))
    if (editingId.value === vehicle.id) cancelEdit()
    notice.value = vehicle.name + ' a été archivé.'
  } catch (exception) {
    error.value = exception.message || 'Impossible d’archiver le véhicule.'
  } finally {
    archivingId.value = null
  }
}

onMounted(loadVehicles)
</script>

<template>
  <main class="garage">
    <header class="garage__header">
      <div class="garage__intro">
        <span class="garage__eyebrow">ESPACE PERSONNEL</span>
        <h1>Mon garage</h1>
        <p>Retrouvez vos véhicules et gardez leur suivi au même endroit.</p>
      </div>
      <div class="garage__summary" aria-live="polite">
        <span class="garage__summary-icon" aria-hidden="true">🚘</span>
        <span class="garage__summary-value">{{ vehicleCount }}</span>
        <span class="garage__summary-label">{{ vehicleCount > 1 ? 'véhicules' : 'véhicule' }}</span>
      </div>
    </header>

    <p v-if="error" class="garage__message garage__message--error" role="alert">{{ error }}</p>
    <p v-if="notice" class="garage__message garage__message--success" role="status">{{ notice }}</p>

    <section class="garage__panel garage__add" aria-labelledby="garage-add-title">
      <div class="garage__section-heading">
        <div>
          <span class="garage__eyebrow">VOTRE PARC</span>
          <h2 id="garage-add-title">Ajouter un véhicule</h2>
        </div>
        <span class="garage__section-mark" aria-hidden="true">＋</span>
      </div>

      <form class="garage__form" @submit.prevent="createVehicle">
        <label class="garage__field">
          <span>Nom du véhicule <b aria-hidden="true">*</b></span>
          <input v-model.trim="name" maxlength="128" required placeholder="Ex. voiture principale" autocomplete="off">
        </label>
        <label class="garage__field">
          <span>Immatriculation</span>
          <input v-model.trim="registration" maxlength="32" placeholder="Ex. AB-123-CD" autocomplete="off">
        </label>
        <label class="garage__field">
          <span>Année</span>
          <input v-model.number="year" type="number" min="1886" :max="new Date().getFullYear() + 1" placeholder="Ex. 2022">
        </label>
        <button class="garage__submit" type="submit" :disabled="saving || !name.trim()">
          <span aria-hidden="true">＋</span>
          {{ saving ? 'Ajout…' : 'Ajouter' }}
        </button>
      </form>
      <p class="garage__hint">Le nom est obligatoire. L’immatriculation et l’année sont facultatives.</p>
    </section>

    <section class="garage__vehicles-section" aria-labelledby="garage-vehicles-title">
      <div class="garage__list-heading">
        <div>
          <span class="garage__eyebrow">VUE D’ENSEMBLE</span>
          <h2 id="garage-vehicles-title">Mes véhicules</h2>
        </div>
        <div class="garage__list-actions">
          <span v-if="!loading" class="garage__list-count">{{ vehicleCount }} au total</span>
          <button class="garage__refresh" type="button" :disabled="loading" @click="loadVehicles" aria-label="Actualiser la liste" title="Actualiser">↻</button>
        </div>
      </div>

      <label v-if="!loading && vehicles.length" class="garage__search">
        <span aria-hidden="true">⌕</span>
        <input v-model="search" type="search" placeholder="Rechercher par nom, immatriculation ou année…" aria-label="Rechercher un véhicule">
        <button v-if="search" type="button" @click="search = ''" aria-label="Effacer la recherche">×</button>
      </label>

      <div v-if="loading" class="garage__state">
        <span class="garage__spinner" aria-hidden="true"></span>
        <p>Chargement de votre garage…</p>
      </div>

      <div v-else-if="filteredVehicles.length" class="garage__grid">
        <article v-for="vehicle in filteredVehicles" :key="vehicle.id" class="garage__vehicle">
          <template v-if="editingId === vehicle.id">
            <div class="garage__vehicle-top">
              <span class="garage__vehicle-icon" aria-hidden="true">✎</span>
              <span class="garage__editing-label">MODIFICATION</span>
            </div>
            <form class="garage__edit-form" @submit.prevent="saveEdit(vehicle)">
              <label class="garage__field">
                <span>Nom du véhicule</span>
                <input v-model.trim="editName" maxlength="128" required>
              </label>
              <label class="garage__field">
                <span>Immatriculation</span>
                <input v-model.trim="editRegistration" maxlength="32" placeholder="Facultatif">
              </label>
              <label class="garage__field">
                <span>Année</span>
                <input v-model.number="editYear" type="number" min="1886" :max="new Date().getFullYear() + 1" placeholder="Facultatif">
              </label>
              <div class="garage__edit-actions">
                <button class="garage__submit" type="submit" :disabled="saving">{{ saving ? 'Enregistrement…' : 'Enregistrer' }}</button>
                <button class="garage__secondary" type="button" :disabled="saving" @click="cancelEdit">Annuler</button>
              </div>
            </form>
          </template>
          <template v-else>
            <div class="garage__vehicle-top">
              <span class="garage__vehicle-icon" aria-hidden="true">🚗</span>
              <div class="garage__vehicle-actions">
                <button class="garage__icon-button" type="button" @click="startEdit(vehicle)" :aria-label="'Modifier ' + vehicle.name" title="Modifier">✎</button>
                <button class="garage__archive" type="button" :disabled="archivingId === vehicle.id" @click="archiveVehicle(vehicle)">
                  {{ archivingId === vehicle.id ? 'Archivage…' : 'Archiver' }}
                </button>
              </div>
            </div>
            <h3>{{ vehicle.name }}</h3>
            <div class="garage__vehicle-details">
              <span v-if="vehicle.registration"><span aria-hidden="true">▤</span> {{ vehicle.registration }}</span>
              <span v-else class="garage__detail-muted">Immatriculation non renseignée</span>
              <span v-if="vehicle.year"><span aria-hidden="true">◷</span> {{ vehicle.year }}</span>
            </div>
          </template>
        </article>
      </div>

      <div v-else-if="vehicles.length" class="garage__empty garage__empty--compact">
        <span class="garage__empty-icon" aria-hidden="true">⌕</span>
        <h3>Aucun résultat</h3>
        <p>Aucun véhicule ne correspond à « {{ search }} ».</p>
        <button class="garage__secondary" type="button" @click="search = ''">Effacer la recherche</button>
      </div>

      <div v-else class="garage__empty">
        <span class="garage__empty-icon" aria-hidden="true">🚙</span>
        <h3>Votre garage est encore vide</h3>
        <p>Ajoutez votre premier véhicule avec le formulaire ci-dessus pour commencer son suivi.</p>
      </div>
    </section>
  </main>
</template>
