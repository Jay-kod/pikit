import { request } from './api';

export const jobsService = {
  /**
   * Fetch active pickup depots in Keffi.
   */
  async getDepots() {
    return request('/depots');
  },

  /**
   * Fetch speed and size tiers with pricing rates.
   */
  async getOptions() {
    return request('/options');
  },

  /**
   * Get an instant itemized price quote for delivery parameters.
   */
  async getQuote(data) {
    return request('/quotes', {
      method: 'POST',
      body: JSON.stringify(data),
    });
  },

  /**
   * List jobs for the authenticated user.
   */
  async getJobs(params = {}) {
    const query = new URLSearchParams(params).toString();
    return request(`/jobs${query ? `?${query}` : ''}`);
  },

  /**
   * Get full details of a specific job (timeline, rider, PIN, photos).
   */
  async getJob(id) {
    return request(`/jobs/${id}`);
  },

  /**
   * Create a new waybill pickup and delivery request.
   */
  async createJob(jobData) {
    return request('/jobs', {
      method: 'POST',
      body: JSON.stringify(jobData),
    });
  },

  /**
   * Cancel an active job request before pickup.
   */
  async cancelJob(id, reason = null) {
    return request(`/jobs/${id}/cancel`, {
      method: 'POST',
      body: JSON.stringify({ reason }),
    });
  },

  /**
   * Initialize Paystack payment for an awaiting_payment job.
   */
  async initializePayment(id) {
    return request(`/jobs/${id}/pay`, {
      method: 'POST',
    });
  },
};
