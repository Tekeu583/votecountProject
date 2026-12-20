// src/services/api/plans.js
import api, { V1 } from './api';

export const plansApi = {
    // Liste des plans Public
    getActivePlans: () => api.get(`${V1}/subscription-plans/active`),
    getForOrganization: (organizationUuid) =>
        api.get(`${V1}/organizations/${organizationUuid}/subscription-plans`),
    getEnterpriseConfiguration: () => api.get(`${V1}/enterprise-subscription-options`),
    getEnterpriseOptionSettings: () => api.get(`${V1}/enterprise-subscription-options/manage`),
    createEnterpriseOption: (data) => api.post(`${V1}/enterprise-subscription-options`, data),
    updateEnterpriseOption: (uuid, data) => api.put(`${V1}/enterprise-subscription-options/${uuid}`, data),
    deleteEnterpriseOption: (uuid) => api.delete(`${V1}/enterprise-subscription-options/${uuid}`),
    quoteEnterprisePlan: (organizationUuid, data) =>
        api.post(`${V1}/organizations/${organizationUuid}/enterprise-subscription/quote`, data),
    createEnterprisePlan: (organizationUuid, data) =>
        api.post(`${V1}/organizations/${organizationUuid}/enterprise-subscription/plan`, data),

    // Admin
    // Liste des plans d'abonnement (admin)
    getAll: (params = {}) => api.get(`${V1}/subscription-plans`, { params }),

    // Détails d'un plan
    get: (uuid) => api.get(`${V1}/subscription-plans/${uuid}`),

    // Créer un plan
    create: (data) => api.post(`${V1}/subscription-plans`, data),

    // Mettre à jour un plan
    update: (uuid, data) => api.put(`${V1}/subscription-plans/${uuid}`, data),

    // Supprimer un plan
    delete: (uuid) => api.delete(`${V1}/subscription-plans/${uuid}`),

    // Activer/désactiver un plan
    toggleStatus: (uuid) => api.post(`${V1}/subscription-plans/${uuid}/toggle-status`),
};
