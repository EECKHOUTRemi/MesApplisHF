import { Controller } from '@hotwired/stimulus';

/**
 * Recalcule côté client les quantités d'ingrédients selon le nombre de portions choisi.
 * Chaque quantité cible porte sa valeur d'origine (pour `base` portions) dans data-base-quantity.
 */
export default class extends Controller {
    static targets = ['input', 'quantity', 'decrement'];
    static values = { base: Number };

    connect() {
        this.formatter = new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 2 });
        this.update();
    }

    increment() {
        this.step(1);
    }

    decrement() {
        this.step(-1);
    }

    step(delta) {
        this.inputTarget.value = Math.max(1, this.current() + delta);
        this.update();
    }

    /** Nombre de portions saisi ; retombe sur la valeur de base si le champ est vide ou invalide. */
    current() {
        const value = parseFloat(this.inputTarget.value);

        return Number.isFinite(value) && value > 0 ? value : this.baseValue;
    }

    update() {
        const ratio = this.current() / this.baseValue;

        this.quantityTargets.forEach((element) => {
            element.textContent = this.formatter.format(parseFloat(element.dataset.baseQuantity) * ratio);
        });
        this.decrementTarget.disabled = this.current() <= 1;
    }
}
