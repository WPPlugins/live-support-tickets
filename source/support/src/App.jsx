import React from "react";
import { Button, Icon } from "semantic-ui-react";

import ContactCheck from "./screens/contactCheck";
import ContactNew from "./screens/contactNew";
import ContactConfirm from "./screens/contactConfirm";
import Ticket from "./screens/ticket";
import List from "./screens/list";
import SupportForm from "./screens/supportForm";
import StaffDrafts from "./screens/staffDrafts";

// Global styles
import "./styles/Layouts.css";
import "./styles/Interface.css";

export default class App extends React.Component {

  //set false before build
  devMode = false;
  devServer = "https://consult.videowhisper.com/";
  version = "2026.11.22.22.47"; //update to current date/time year.month.day.hour.minute for each build to stamp it (can be used for support/debug to identify version in use)
  // /wp-admin/admin-ajax.php?action=vws_app
  // /wp-json/video-live-support/v1/

//Form http://localhost:3000/?form=Register

  constructor(props) {
    super(props);

    // Load saved mode from localStorage; fallback to 'auto' (use server default)
    const savedMode = (typeof localStorage !== 'undefined' && localStorage.getItem('vws_mode')) || 'auto';

    this.state = {
      language: "en-us",
      flag: "us",
      cansLoaded: false,
      cans: [],
      openTicket: 0,
      openCode: "",
      openRep: "",
      contactCheck: false,
      contactConfirmed: false,
      server: this.server,
      screen: "contactCheck",
      devMode: this.devMode,
      session: { login: 0, nonce: "", confirmed: false },
      contact: { id: 0, name: "", contact: "", type: "", confirmed: "" },
      balance: 0,
      contact_id: 0,
      ticket_id: 0,
      pin: "",
      confirm: "",
      content_id: 0,
      creator_id: 0,
      config: {
        text: {},
        darkMode: false,
        className: "", //inverted
        backgroundColor: "#EEEEEE", //#333333
      },
      userMode: savedMode, // 'auto' | 'light' | 'dark' | 'system'
    };

    const vwParams = window.VideoWhisperSupport;
    if (vwParams) {
      if (vwParams.server) this.server = vwParams.server;
      if (vwParams.devMode) this.devMode = true;
    }

    if (this.devMode) if (!this.server) this.server = this.devServer;

    // System dark-mode media query listener
    this.systemDarkQuery = (typeof window !== 'undefined' && window.matchMedia)
      ? window.matchMedia('(prefers-color-scheme: dark)')
      : null;
    this.systemDarkHandler = () => {
      if (this.state.userMode === 'system') this.forceUpdate();
    };

    console.log("videowhisperSupport", this.version);
    if (!this.server)
      console.log(
        "videowhisperSupport/App Server URL Missing: App requires window.VideoWhisperSupport.server parameter.",
        window.VideoWhisperSupport
      );
    if (this.devMode) console.log("videowhisperSupport/App", this.server);
  }

  componentDidMount() {
    if (this.systemDarkQuery) {
      if (this.systemDarkQuery.addEventListener) {
        this.systemDarkQuery.addEventListener('change', this.systemDarkHandler);
      } else {
        // Safari < 14 fallback
        this.systemDarkQuery.addListener(this.systemDarkHandler);
      }
    }

    // FansPaysite: re-render when the theme toggle fires vws-theme-change.
    // FansPaysite is authoritative when active, so always re-render regardless of userMode.
    this.fanspaysiteThemeHandler = () => {
      const vwParams = window.VideoWhisperSupport;
      if (vwParams && vwParams.fanspaysite) {
        this.forceUpdate();
      }
    };
    document.addEventListener('vws-theme-change', this.fanspaysiteThemeHandler);
  }

  componentWillUnmount() {
    if (this.systemDarkQuery) {
      if (this.systemDarkQuery.removeEventListener) {
        this.systemDarkQuery.removeEventListener('change', this.systemDarkHandler);
      } else {
        this.systemDarkQuery.removeListener(this.systemDarkHandler);
      }
    }
    document.removeEventListener('vws-theme-change', this.fanspaysiteThemeHandler);
  }

  // Compute whether dark mode is active based on userMode + server config.
  // When FansPaysite integration is active, html[data-theme] is always authoritative
  // so that runtime theme-toggle changes propagate immediately regardless of userMode.
  computeIsDark() {
    // FansPaysite takes absolute priority when integration is active.
    const vwParams = window.VideoWhisperSupport;
    if (vwParams && vwParams.fanspaysite && typeof document !== 'undefined') {
      const htmlTheme = document.documentElement.getAttribute('data-theme');
      if (htmlTheme) return htmlTheme === 'dark';
    }
    const { state } = this;
    const mode = state.userMode;
    if (mode === 'light')  return false;
    if (mode === 'dark')   return true;
    if (mode === 'system') return this.systemDarkQuery ? this.systemDarkQuery.matches : false;
    // 'auto' — fall back to server-configured default.
    return state.config.darkMode || false;
  }

  // Change mode, persist to localStorage and server
  setMode = (mode) => {
    if (typeof localStorage !== 'undefined') localStorage.setItem('vws_mode', mode);
    this.setState({ userMode: mode });

    // Best-effort save to server (fire and forget)
    const { state } = this;
    const contactId  = state.contact?.id || state.contact_id;
    const confirmPin = state.confirm || '';
    const ticketPin  = state.pin || '';
    if (contactId && this.server) {
      const params = new FormData();
      params.append('contact_id', contactId);
      params.append('confirm',    confirmPin);
      params.append('pin',        ticketPin);
      params.append('name',       'vws_mode');
      params.append('value',      mode);
      if (state.session?.nonce) params.append('_wpnonce', state.session.nonce);
      fetch(this.server + '/wp-admin/admin-ajax.php?action=vws_contact_option', {
        method: 'POST',
        credentials: 'include',
        body: params,
      }).catch(() => {});
    }
  };

  appStateUpdate = (newState, update) => {
    if (this.devMode)
      console.log("videowhisperSupport/App appStateUpdate", newState, update);

    // If server sends a saved userMode and user has no local preference, apply it
    if (newState.config?.userMode) {
      const localPref = (typeof localStorage !== 'undefined') && localStorage.getItem('vws_mode');
      if (!localPref) {
        newState = { ...newState, userMode: newState.config.userMode };
      }
    }

    this.setState(newState, () => {
      if (update) if (update.screen) this.selectScreen();
    });
  };

  selectScreen() {
    const { state } = this;

    //url parameters
    const urlParams = new URLSearchParams(window ? window.location.search : {});

    var contact_id = urlParams.get("contact"); //contact id number
    const confirm = urlParams.get("confirm"); //contact confirm code
    var code = urlParams.get("code"); //ticket access code
    var rep = urlParams.get("rep"); //representative contact confirm code

    var list = urlParams.get("list"); //list tickets
    var ticket_id = urlParams.get("ticket"); //ticket id number
    var form = urlParams.get("form"); //form name
    var department = urlParams.get("department"); //department name

    if (this.state.lead?.form_name) form = this.state.lead.form_name;

    //niche
    var content_id = urlParams.get("content"); //ticket for content
    var creator_id = urlParams.get("creator"); //ticket for a creator
    var site_id = urlParams.get("site"); //ticket from site

    //list filters
    var filterContact = urlParams.get("filterContact"); //filter by contact
    var filterContactName = urlParams.get("filterContactName"); //filter by contact name

    //JS embed parameters
    const vwParams = window.VideoWhisperSupport;
    if (vwParams) {
      if (vwParams.contact) if (!contact_id) contact_id = vwParams.contact;
      if (vwParams.rep) if (!rep) rep = vwParams.rep;
      if (vwParams.code) if (!code) code = vwParams.code;
      if (vwParams.list) if (!list) list = vwParams.list;
      if (vwParams.form) if (!form) form = vwParams.form;
      if (vwParams.department) if (!department) department = vwParams.department;
      if (vwParams.ticket) if (!ticket_id) ticket_id = vwParams.ticket;

      //filters
      if (vwParams.filterContact) if (!filterContact) filterContact = vwParams.filterContact;
      if (vwParams.filterContactName) if (!filterContactName) filterContactName = vwParams.filterContactName;
    }

    if (!rep) rep = '';

    if (this.devMode)
      console.log(
        "videowhisperSupport/App selectScreen",
        urlParams.toString(),
        vwParams,
        state
      );

    //open ticket from list
    if (state.openTicket) {
      this.setState({
        ticket_id: state.openTicket,
        pin: state.openCode,
        screen: "ticket",
      });
      return;
    }

    //list
    if (list)
      if (contact_id && (confirm || rep)) {
        //from params
        this.setState({
          contact_id: contact_id,
          confirm: confirm,
          rep: rep,
          filterContact: state.filterContact ? state.filterContact : filterContact, //do not overwrite state
          filterContactName: state.filterContactName ? state.filterContactName : filterContactName,
          screen: "list",
        });
        return;
      } else if (state.contact_id && (state.rep || state.confirm)) {
        //from state
        this.setState({ screen: "list" });
        return;
      }

      //confirm first if code available
      if (contact_id && confirm && !this.state.contact.confirmed) {
        //contact confirm
        this.setState({
          contact_id: contact_id,
          ticket_id: ticket_id,
          confirm: confirm,
          form: form,
          screen: "contactConfirm",
        });
        return;
      }

    if (ticket_id && contact_id && (code || rep)) {
      //ticket
      this.setState(
        {
          ticket_id: ticket_id,
          contact_id: contact_id,
          confirm: confirm,
          pin: code,
          rep: rep,
          screen: "ticket",
        },
        () => {
          if (this.devMode)
            console.log("videowhisperSupport/App selectScreen2", this.state);
        }
      );
      return;
    }

    if (!this.state.contactCheck) {
      //check web login
      this.setState({ form: form, screen: "contactCheck" });
      return;
    }

    if (form && this.state.contact && this.state.contact.confirmed) {
      this.setState({ form: form, screen: "form" }); //update form
      return;
    }

    if (this.state.contact && this.state.contact.confirmed) {
      //create new ticket if contact confirmed
      this.setState({ screen: "ticket", department: department });
      return;
    } else {
      this.setState({
        content_id: content_id,
        creator_id: creator_id,
        site_id: site_id,
        form: form,
        department: department,
        screen: "contactNew",
      }); //or create contact
      return;
    }
  }

  render() {
    const { state } = this;

    if (!this.server) return <div id="appContainer">No server URL is configured.  v:{this.version} d:{this.devMode}</div>;

    // Derive effective dark/light from userMode
    const isDark = this.computeIsDark();
    const effectiveConfig = {
      ...state.config,
      darkMode: isDark,
      className: isDark ? 'inverted' : '',
      backgroundColor: isDark ? '#1B1C1D' : (state.config.backgroundColor || '#EEEEEE'),
    };
    const effectiveState = (
      isDark !== state.config.darkMode ||
      effectiveConfig.className !== state.config.className ||
      effectiveConfig.backgroundColor !== state.config.backgroundColor
    ) ? { ...state, config: effectiveConfig } : state;

    var buffer = [];

    switch (
      state.screen // first: contactCheck
    ) {
      case "contactCheck": //ajax
        buffer.push(
          <ContactCheck
            key={state.screen}
            callURL={
              this.server +
              "/wp-admin/admin-ajax.php?action=vws_app&task=contact_login"
            }
            appState={effectiveState}
            appStateUpdate={this.appStateUpdate}
          />
        );
        break;

      case "contactNew":
        buffer.push(
          <ContactNew
            key={state.screen}
            callURL={this.server + "/wp-json/video-live-support/v1/contact_new"}
            confirmURL={this.server + "/wp-json/video-live-support/v1/contact_confirm"}
            appState={effectiveState}
            appStateUpdate={this.appStateUpdate}
          />
        );
        break;

      case "contactConfirm":
        buffer.push(
          <ContactConfirm
            key={state.screen}
            callURL={
              this.server + "/wp-json/video-live-support/v1/contact_confirm"
            }
            appState={effectiveState}
            appStateUpdate={this.appStateUpdate}
          />
        );
        break;

      case "staffDrafts":
        buffer.push(<StaffDrafts key="StaffDrafts" callURL={this.server + "/wp-json/vws-conversations/v1/drafts"} appState={effectiveState} appStateUpdate={this.appStateUpdate} />);
        break;

      case "ticket":
        buffer.push(
          <Ticket
            key="Ticket"
            callURL={this.server + "/wp-json/video-live-support/v1/ticket"}
            appState={effectiveState}
            appStateUpdate={this.appStateUpdate}
          />
        );
        break;

      case "list":
        buffer.push(
          <List
            key="List"
            callURL={this.server + "/wp-json/video-live-support/v1/list"}
            appState={effectiveState}
            appStateUpdate={this.appStateUpdate}
          />
        );
        break;

      case "form":
        buffer.push(
          <SupportForm
            key="Form"
            callURL={this.server + "/wp-json/video-live-support/v1/form"}
            appState={effectiveState}
            appStateUpdate={this.appStateUpdate}
          />
        );
        break;

      default:
        if (this.devMode)
          buffer.push(
            <div key="default">
              <h2>DevMode: Screen Not Found</h2>
              <b>{state.screen}</b>
              <br />
              {this.devServer}
            </div>
          );
        else
          buffer.push(
            <div key="default">
              <h2>Good</h2>
              {state.screen}
            </div>
          );
    }

    // Mode toggle control — small overlay in top-right of container
    const modeToggle = (
      <div className="vwsModeToggle" key="modeToggle" role="group" aria-label="Color mode">
        <Button.Group size="mini">
          <Button
            icon
            compact
            active={state.userMode === 'light'}
            aria-label="Light mode"
            aria-pressed={state.userMode === 'light'}
            title="Light Mode"
            onClick={() => this.setMode('light')}
            inverted={isDark}
          >
            <Icon name="sun" aria-hidden="true" />
          </Button>
          <Button
            icon
            compact
            active={state.userMode === 'dark'}
            aria-label="Dark mode"
            aria-pressed={state.userMode === 'dark'}
            title="Dark Mode"
            onClick={() => this.setMode('dark')}
            inverted={isDark}
          >
            <Icon name="moon" aria-hidden="true" />
          </Button>
          <Button
            icon
            compact
            active={state.userMode === 'system'}
            aria-label="System mode"
            aria-pressed={state.userMode === 'system'}
            title="System Mode"
            onClick={() => this.setMode('system')}
            inverted={isDark}
          >
            <Icon name="desktop" aria-hidden="true" />
          </Button>
          <Button
            icon
            compact
            active={state.userMode === 'auto'}
            aria-label="Default mode"
            aria-pressed={state.userMode === 'auto'}
            title="Default (plugin setting)"
            onClick={() => this.setMode('auto')}
            inverted={isDark}
          >
            <Icon name="adjust" aria-hidden="true" />
          </Button>
        </Button.Group>
      </div>
    );

    // When FansPaysite integration is active its own theme toggle is the mode controller;
    // hide the in-app toggle to avoid confusion.
    const isFanspaysite = !!(window.VideoWhisperSupport && window.VideoWhisperSupport.fanspaysite);

    return (
      <div
        id="appContainer"
        className={isDark ? 'vwsDark' : 'vwsLight'}
        style={{ backgroundColor: effectiveConfig.backgroundColor }}
      >
        {!isFanspaysite && modeToggle}
        {effectiveConfig.siteAdmin && state.screen !== "staffDrafts" && <Button type="button" size="small" style={{ margin: "0.5em" }} onClick={() => this.setState({ staffDraftReturn: state.screen, screen: "staffDrafts" })}>{effectiveConfig.text?.["Conversation Drafts"] || "Conversation Drafts"}</Button>}
        {buffer}
      </div>
    );
  }
}
