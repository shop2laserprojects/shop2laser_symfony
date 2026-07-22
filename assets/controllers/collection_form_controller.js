import { Controller } from "@hotwired/stimulus"

export default class extends Controller {
    static targets = ["container", "item", "prototype"]
    static values = { prototypeName: String }

    connect() {
        this.index = this.containerTarget.children.length
    }

    addItem(event) {
        event.preventDefault()
        
        const prototype = this.prototypeTarget.innerHTML
        const newForm = prototype.replace(new RegExp(this.prototypeNameValue, 'g'), this.index)
        
        // Create a temporary container to parse the HTML
        const temp = document.createElement('div')
        temp.innerHTML = newForm
        
        // Wrap the form fields in the styled container
        const wrapper = document.createElement('div')
        wrapper.className = 'border border-gray-200 rounded-lg p-4 bg-gray-50'
        wrapper.setAttribute('data-collection-form-target', 'item')
        
        // Add header with remove button
        const header = document.createElement('div')
        header.className = 'flex justify-between items-start mb-3'
        header.innerHTML = `
            <h3 class="text-lg font-medium text-gray-900">Kanal-Konfiguration</h3>
            <button type="button" 
                    data-action="click->collection-form#removeItem"
                    class="text-red-600 hover:text-red-800 focus:outline-none">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </button>
        `
        
        // Add grid container for form fields
        const grid = document.createElement('div')
        grid.className = 'grid grid-cols-1 md:grid-cols-3 gap-4'
        
        // Move form fields to grid and style them
        const formFields = temp.children
        for (let i = 0; i < formFields.length; i++) {
            const field = formFields[i]
            if (field.tagName === 'DIV') {
                // Style the form field
                const label = field.querySelector('label')
                const input = field.querySelector('input, select')
                
                if (label) {
                    label.className = 'block text-sm font-medium text-gray-700 mb-1'
                }
                
                if (input) {
                    input.className = 'w-full bg-white px-3 py-2 border border-gray-300 rounded-md shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500'
                }
                
                grid.appendChild(field)
            }
        }
        
        wrapper.appendChild(header)
        wrapper.appendChild(grid)
        
        this.containerTarget.appendChild(wrapper)
        this.index++
    }

    removeItem(event) {
        event.preventDefault()
        event.target.closest('[data-collection-form-target="item"]').remove()
    }
}
