<?php
// This file is part of Invitation for Moodle - https://moodle.org/
//
// Invitation is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Invitation is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Invitation-aware signup wrapper. Pre-fills (and enforces) the email from the
 * invitation token, so the freshly-created account matches the invite and can
 * accept it after email confirmation.
 *
 * @package    enrol_invitation
 */

require('../../config.php');
require_once($CFG->libdir . '/authlib.php');
require_once($CFG->dirroot . '/login/lib.php');
require_once($CFG->dirroot . '/user/editlib.php');

// On POST the core signup form does not preserve query-string params, so fall back
// to the token we stashed in the session during the initial GET.
$token = optional_param('token', '', PARAM_ALPHANUM);
if (empty($token) && !empty($SESSION->enrol_invitation_signup_token)) {
    $token = $SESSION->enrol_invitation_signup_token;
}
if (empty($token)) {
    throw new moodle_exception('missingparam', 'error', '', 'token');
}
$SESSION->enrol_invitation_signup_token = $token;
$inviteurl = new moodle_url('/enrol/invitation/enrol.php', ['token' => $token]);

$invitation = $DB->get_record('enrol_invitation', ['token' => $token, 'tokenused' => false]);
if (empty($invitation) || $invitation->timeexpiration < time()) {
    // Let enrol.php render the expired/invalid message.
    redirect($inviteurl);
}

if (isloggedin() && !isguestuser()) {
    redirect($inviteurl);
}

$authplugin = signup_is_enabled();
if (!$authplugin) {
    throw new moodle_exception('notlocalisederrormessage', 'error', '', 'Self-registration is not enabled on this site.');
}

$PAGE->set_url(new moodle_url('/enrol/invitation/signup.php', ['token' => $token]));
$PAGE->set_context(context_system::instance());

$mform = $authplugin->signup_form();
$mform->set_data([
    'email'  => $invitation->email,
    'email2' => $invitation->email,
]);

if ($mform->is_cancelled()) {
    redirect(get_login_url());
} else if ($user = $mform->get_data()) {
    // Defensive: enforce the invitation email server-side regardless of submitted value.
    $user->email = $invitation->email;
    $user->email2 = $invitation->email;

    $user = signup_setup_new_user($user);

    // Send the user back to the invite link after email confirmation.
    $SESSION->wantsurl = $inviteurl->out(false);
    unset($SESSION->enrol_invitation_signup_token);

    core_login_post_signup_requests($user);
    $authplugin->user_signup($user, true); // Prints notice and exits.
    exit;
}

$pagetitle = get_string('newaccount');
$PAGE->set_title($pagetitle);
$PAGE->navbar->add($pagetitle);

echo $OUTPUT->header();
echo $OUTPUT->heading($pagetitle);
echo $OUTPUT->box(get_string('invitationwelcome_emailnotice', 'enrol_invitation', s($invitation->email)));
$mform->display();
echo $OUTPUT->footer();
