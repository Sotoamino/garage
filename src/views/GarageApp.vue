<script setup>
import { computed, onMounted, ref } from 'vue'

const vehicles = ref([])
const loading = ref(true)
const saving = ref(false)
const archivingId = ref(null)
const error = ref('')
const notice = ref('')
const search = ref('')
const sortBy = ref('recent')
const dialogOpen = ref(false)
const editingVehicle = ref(null)
const form = ref({ name: '', registration: '', year: '' })

const endpoint = () => OC.generateUrl('/ocs/v2.php/apps/garage/api/v1/vehicles?format=json')
const vehicleCount = computed(() => vehicles.value.length)
const registrationCount = computed(() => vehicles.value.filter(v => String(v.registration ?? '').trim()).length)
const yearValues = computed(() => vehicles.value.map(v => Number(v.year)).filter(y => Number.isInteger(y) && y > 0))
const newestYear = computed(() => yearValues.value.length ? Math.max(...yearValues.value) : null)
const oldestYear = computed(() => yearValues.value.length ? Math.min(...yearValues.value) : null)
const registrationRate = computed(() => vehicleCount.value ? Math.round(registrationCount.value / vehicleCount.value * 100) : 0)

const filteredVehicles = computed(() => {
  const term = search.value.trim().toLocaleLowerCase('fr')
  const result = vehicles.value.filter(vehicle => [
    vehicle.name, vehicle.registration, vehicle.year,
  ].some(value => String(value ?? '').toLocaleLowerCase('fr').includes(term)))
  return result.sort((a, b) => {
    if (sortBy.value === 'name') return String(a.name).localeCompare(String(b.name), 'fr')
    if (sortBy.value === 'year') return Number(b.year || 0) - Number(a.year || 0)
    return Number(b.created_at || 0) - Number(a.created_at || 0) || Number(b.id) - Number(a.id)
  })
})

function formatDate(timestamp) {
  if (!timestamp) return 'Date inconnue'
  return new Intl.DateTimeFormat('fr-FR', { dateStyle: 'medium' }).format(new Date(Number(timestamp) * 1000))
}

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
  if (raw.trim()) {
    try { payload = JSON.parse(raw) } catch {
      throw new Error('Le serveur a renvoyé une réponse illisible.')
    }
  }
  const meta = payload?.ocs?.meta
  const ocsStatus = Number(meta?.statuscode ?? 0)
  if (!response.ok || ocsStatus >= 400 || meta?.status === 'failure') {
    throw new Error(payload?.ocs?.data?.message || payload?.message || meta?.message || 'Erreur HTTP ' + response.status)
  }
  return payload?.ocs?.data ?? payload?.data ?? payload
}

async function loadVehicles() {
  loading.value = true
  error.value = ''
  try {
    const data = await apiRequest()
    if (!Array.isArray(data)) throw new Error('La réponse du serveur ne contient pas une liste de véhicules.')
    vehicles.value = data
  } catch (exception) {
    error.value = exception.message || 'Impossible de charger le parc automobile.'
  } finally {
    loading.value = false
  }
}

function openCreate() {
  editingVehicle.value = null
  form.value = { name: '', registration: '', year: '' }
  error.value = ''
  dialogOpen.value = true
}

function openEdit(vehicle) {
  editingVehicle.value = vehicle
  form.value = {
    name: vehicle.name ?? '',
    registration: vehicle.registration ?? '',
    year: vehicle.year ?? '',
  }
  error.value = ''
  dialogOpen.value = true
}

function closeDialog() {
  if (saving.value) return
  dialogOpen.value = false
  editingVehicle.value = null
}

async function saveVehicle() {
  if (!form.value.name.trim()) return
  saving.value = true
  error.value = ''
  notice.value = ''
  try {
    const payload = {
      name: form.value.name.trim(),
      registration: form.value.registration.trim() || null,
      year: form.value.year ? Number(form.value.year) : null,
    }
    if (editingVehicle.value) {
      await apiRequest('/' + editingVehicle.value.id, { method: 'PUT', body: JSON.stringify(payload) })
    } else {
      await apiRequest('', { method: 'POST', body: JSON.stringify(payload) })
    }
    const wasEditing = Boolean(editingVehicle.value)
    dialogOpen.value = false
    editingVehicle.value = null
    await loadVehicles()
    if (!error.value) notice.value = wasEditing ? 'Véhicule mis à jour.' : 'Véhicule ajouté à votre garage.'
  } catch (exception) {
    error.value = exception.message || 'Impossible d’enregistrer le véhicule.'
  } finally {
    saving.value = false
  }
}

async function archiveVehicle(vehicle) {
  if (!window.confirm('Archiver ' + vehicle.name + ' ?\nIl sera retiré du parc actif, sans suppression définitive de son historique.')) return
  archivingId.value = vehicle.id
  error.value = ''
  notice.value = ''
  try {
    await apiRequest('/' + vehicle.id, { method: 'DELETE' })
    vehicles.value = vehicles.value.filter(item => String(item.id) !== String(vehicle.id))
    notice.value = vehicle.name + ' a été archivé.'
  } catch (exception) {
    error.value = exception.message || 'Impossible d’archiver ce véhicule.'
  } finally {
    archivingId.value = null
  }
}

onMounted(loadVehicles)
</script>

<template>
  <main class="garage-dashboard">
    <header class="gd-hero">
      <div class="gd-hero-copy">
        <span class="gd-kicker">ESPACE PERSONNEL <span class="gd-kicker-dot"></span> AUTOMOBILE</span>
        <h1>Tableau de bord</h1>
        <p>Une vue claire de votre parc automobile, au même endroit.</p>
      </div>
      <button class="gd-primary gd-hero-action" type="button" @click="openCreate">
        <span aria-hidden="true">＋</span> Ajouter un véhicule
      </button>
    </header>

    <div v-if="error" class="gd-alert gd-alert-error" role="alert">
      <span aria-hidden="true">!</span><p>{{ error }}</p>
      <button type="button" aria-label="Fermer" @click="error = ''">×</button>
    </div>
    <div v-if="notice" class="gd-alert gd-alert-success" role="status">
      <span aria-hidden="true">✓</span><p>{{ notice }}</p>
      <button type="button" aria-label="Fermer" @click="notice = ''">×</button>
    </div>

    <section class="gd-stats" aria-label="Indicateurs du parc">
      <article class="gd-stat gd-stat-featured">
        <div class="gd-stat-top"><span class="gd-stat-icon">🚘</span><span class="gd-stat-label">PARC ACTIF</span></div>
        <strong>{{ loading ? '—' : vehicleCount }}</strong>
        <span class="gd-stat-caption">{{ vehicleCount > 1 ? 'véhicules enregistrés' : 'véhicule enregistré' }}</span>
      </article>
      <article class="gd-stat">
        <div class="gd-stat-top"><span class="gd-stat-icon gd-icon-blue">▤</span><span class="gd-stat-label">IDENTIFICATION</span></div>
        <strong>{{ loading ? '—' : registrationCount }}<small v-if="!loading"> / {{ vehicleCount }}</small></strong>
        <span class="gd-stat-caption">immatriculations renseignées</span>
        <div class="gd-progress"><span :style="{ width: registrationRate + '%' }"></span></div>
      </article>
      <article class="gd-stat">
        <div class="gd-stat-top"><span class="gd-stat-icon gd-icon-violet">◷</span><span class="gd-stat-label">ANNÉE MODÈLE</span></div>
        <strong>{{ loading ? '—' : (newestYear ?? '—') }}</strong>
        <span class="gd-stat-caption">{{ oldestYear ? 'Plus ancien : ' + oldestYear : 'Année non renseignée' }}</span>
      </article>
      <article class="gd-stat">
        <div class="gd-stat-top"><span class="gd-stat-icon gd-icon-green">✓</span><span class="gd-stat-label">COMPLÉTUDE</span></div>
        <strong>{{ loading ? '—' : registrationRate }}<small v-if="!loading">%</small></strong>
        <span class="gd-stat-caption">des véhicules identifiés</span>
      </article>
    </section>

    <section class="gd-content">
      <div class="gd-main-column">
        <div class="gd-section-head">
          <div>
            <span class="gd-kicker">VOTRE PARC</span>
            <h2>Mes véhicules <span class="gd-count">{{ vehicleCount }}</span></h2>
          </div>
          <button class="gd-quiet-button" type="button" :disabled="loading" @click="loadVehicles" title="Actualiser" aria-label="Actualiser le parc">↻</button>
        </div>

        <div v-if="!loading && vehicles.length" class="gd-toolbar">
          <label class="gd-search">
            <span aria-hidden="true">⌕</span>
            <input v-model="search" type="search" placeholder="Rechercher un véhicule…" aria-label="Rechercher un véhicule">
            <button v-if="search" type="button" @click="search = ''" aria-label="Effacer la recherche">×</button>
          </label>
          <label class="gd-sort">
            <span>Trier</span>
            <select v-model="sortBy" aria-label="Trier les véhicules">
              <option value="recent">Plus récents</option>
              <option value="name">Nom</option>
              <option value="year">Année modèle</option>
            </select>
          </label>
        </div>

        <div v-if="loading" class="gd-state">
          <span class="gd-spinner"></span><strong>Chargement de votre garage</strong><p>Récupération des véhicules…</p>
        </div>
        <div v-else-if="filteredVehicles.length" class="gd-vehicle-grid">
          <article v-for="vehicle in filteredVehicles" :key="vehicle.id" class="gd-vehicle-card">
            <div class="gd-vehicle-cover">
              <span class="gd-car-mark" aria-hidden="true">🚘</span>
              <span class="gd-status"><i></i> ACTIF</span>
              <button class="gd-more" type="button" @click="openEdit(vehicle)" :aria-label="'Modifier ' + vehicle.name" title="Modifier">···</button>
            </div>
            <div class="gd-vehicle-body">
              <div class="gd-vehicle-title">
                <div><h3>{{ vehicle.name }}</h3><p>{{ vehicle.registration || 'Immatriculation non renseignée' }}</p></div>
                <span v-if="vehicle.year" class="gd-year">{{ vehicle.year }}</span>
              </div>
              <div class="gd-vehicle-meta">
                <span><b>Ajouté le</b>{{ formatDate(vehicle.created_at) }}</span>
                <span><b>Année modèle</b>{{ vehicle.year || 'Non renseignée' }}</span>
              </div>
              <div class="gd-card-actions">
                <button class="gd-outline-button" type="button" @click="openEdit(vehicle)">Modifier les informations</button>
                <button class="gd-archive-button" type="button" :disabled="archivingId === vehicle.id" @click="archiveVehicle(vehicle)">
                  {{ archivingId === vehicle.id ? 'Archivage…' : 'Archiver' }}
                </button>
              </div>
            </div>
          </article>
        </div>
        <div v-else-if="vehicles.length" class="gd-empty gd-empty-search">
          <span class="gd-empty-symbol">⌕</span><h3>Aucun résultat</h3>
          <p>Essayez un autre nom, une autre immatriculation ou une autre année.</p>
          <button class="gd-outline-button" type="button" @click="search = ''">Effacer la recherche</button>
        </div>
        <div v-else class="gd-empty">
          <span class="gd-empty-symbol">🚙</span>
          <h3>Votre garage commence ici</h3>
          <p>Ajoutez votre premier véhicule pour commencer à construire son historique et suivre son entretien.</p>
          <button class="gd-primary" type="button" @click="openCreate">＋ Ajouter mon premier véhicule</button>
        </div>
      </div>

      <aside class="gd-side-column">
        <section class="gd-side-panel">
          <div class="gd-side-heading"><span class="gd-kicker">EN UN COUP D’ŒIL</span><span class="gd-side-symbol">◈</span></div>
          <h3>État de votre parc</h3>
          <p class="gd-side-description">Les informations actuellement renseignées sur vos véhicules.</p>
          <div class="gd-completion-row"><span>Immatriculation</span><strong>{{ loading ? '—' : registrationRate + '%' }}</strong></div>
          <div class="gd-progress gd-progress-large"><span :style="{ width: registrationRate + '%' }"></span></div>
          <div class="gd-side-divider"></div>
          <div class="gd-side-fact"><span>Véhicules actifs</span><strong>{{ loading ? '—' : vehicleCount }}</strong></div>
          <div class="gd-side-fact"><span>Années renseignées</span><strong>{{ loading ? '—' : yearValues.length }} / {{ vehicleCount }}</strong></div>
        </section>

        <section class="gd-side-panel gd-tip-panel">
          <span class="gd-tip-icon">✦</span>
          <span class="gd-kicker">CONSEIL</span>
          <h3>Gardez votre dossier à jour</h3>
          <p>Renseignez l’immatriculation et l’année modèle pour retrouver facilement chaque véhicule.</p>
          <button class="gd-text-button" type="button" @click="openCreate">Ajouter un véhicule <span>→</span></button>
        </section>
        <div class="gd-version-note">GARAGE <span>•</span> VOTRE ESPACE AUTOMOBILE</div>
      </aside>
    </section>

    <div v-if="dialogOpen" class="gd-modal-backdrop" @click.self="closeDialog" @keydown.esc="closeDialog">
      <section class="gd-modal" role="dialog" aria-modal="true" :aria-labelledby="'gd-modal-title'">
        <div class="gd-modal-head">
          <div><span class="gd-kicker">{{ editingVehicle ? 'VOTRE PARC' : 'NOUVEAU VÉHICULE' }}</span>
            <h2 id="gd-modal-title">{{ editingVehicle ? 'Modifier le véhicule' : 'Ajouter un véhicule' }}</h2></div>
          <button class="gd-modal-close" type="button" @click="closeDialog" aria-label="Fermer">×</button>
        </div>
        <form class="gd-form" @submit.prevent="saveVehicle">
          <label><span>Nom du véhicule <b>*</b></span><input v-model.trim="form.name" maxlength="128" required autofocus placeholder="Ex. voiture principale"></label>
          <label><span>Immatriculation</span><input v-model.trim="form.registration" maxlength="32" placeholder="Ex. AB-123-CD"></label>
          <label><span>Année modèle</span><input v-model.number="form.year" type="number" min="1886" :max="new Date().getFullYear() + 1" placeholder="Ex. 2022"></label>
          <p v-if="error" class="gd-form-error" role="alert">{{ error }}</p>
          <div class="gd-modal-actions">
            <button class="gd-outline-button" type="button" :disabled="saving" @click="closeDialog">Annuler</button>
            <button class="gd-primary" type="submit" :disabled="saving || !form.name.trim()">{{ saving ? 'Enregistrement…' : (editingVehicle ? 'Enregistrer' : 'Ajouter au garage') }}</button>
          </div>
        </form>
      </section>
    </div>
  </main>
</template>
