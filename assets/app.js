// Stimulus est démarré une seule fois, dans stimulus_bootstrap.js.
import './stimulus_bootstrap.js';
import $ from 'jquery';
import select2 from 'select2';
import 'select2/dist/css/select2.min.css';

select2(window, $);
window.$ = window.jQuery = $;
