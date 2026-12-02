import React, { Component } from 'react';
import ReactDOM from 'react-dom';

import PropTypes from 'prop-types';

import ChatMessage from './ChatMessage';
import MessageReadObserver from './MessageReadObserver';

export default class ChatHistory extends Component {

  //props (expected component properties)
  static propTypes = {
	appState: PropTypes.object.isRequired,
	appStateUpdate: PropTypes.func.isRequired,

	messages: PropTypes.array.isRequired,
	messageEdit: PropTypes.func,
	onMessagesRead: PropTypes.func,
	unreadFromId: PropTypes.number,
 };



  constructor(props) {
	 super(props);

	 this.devMode = props.appState.devMode;
	 
	 this.messageRefs = {};

	 this.state = {
		 container: null,
	
	 };

 }


 txt = (text) =>
 {
   //handle text translations from config
   const { props } = this;
   if (!props.appState.config) return text;
   if (text in props.appState.config.text) return props.appState.config.text[text];

   return text;
 }
 
  onScroll = () => {
 
	const { refs } = this;
	const scrollTop = refs.messageList.scrollTop;
   
	if (scrollTop === 0) {
	}

  };

  scrollToBottom = () => {
	const { messageList } = this.refs;
	const scrollHeight = messageList.scrollHeight;
	const height = messageList.clientHeight;
	const maxScrollTop = scrollHeight - height;
	ReactDOM.findDOMNode(messageList).scrollTop = maxScrollTop > 0 ? maxScrollTop : 0;
	
	console.log('components/ChatHistory scrollToBottom', maxScrollTop, scrollHeight, height);
  }

  messageClick = (e, messageID, userName) =>
  {
	e.stopPropagation();

	const { props } = this;

	 if(this.devMode) console.log('components/ChatHistory messageClick',messageID, userName, this.devMode, e, props.messages.find(x => x.ID === messageID) );

    if (props.appState.chatMentionMessage != messageID || props.appState.chatMentionUser != userName) 
    props.appStateUpdate({chatMentionMessage: messageID, chatMentionUser: userName});
  }

  messageScroll = (e, messageID) =>
  {
	if(this.devMode) console.log('components/ChatHistory messageScroll', messageID, this.messageRefs[messageID]);
	e.stopPropagation();
	
	if (this.messageRefs) if (this.messageRefs[messageID]) if (this.messageRefs[messageID].current)
	this.messageRefs[messageID].current.scrollIntoView({
	  behavior: 'smooth',
	  block: 'start',
	});

  }

  componentDidMount() {
    this.updateReadObserver();
  }

  componentDidUpdate() {
    this.updateReadObserver();
  }

  componentWillUnmount() {
    this.readObserver?.disconnect();
  }

  updateReadObserver() {
    const root = this.refs.messageList;
    if (!this.props.onMessagesRead || typeof IntersectionObserver !== 'function' || this.readRoot !== root) {
      this.readObserver?.disconnect();
      this.readObserver = null;
    }
    if (!this.props.onMessagesRead || typeof IntersectionObserver !== 'function' || !root) return;
    if (!this.readObserver) {
      this.readRoot = root;
      this.readObserver = new MessageReadObserver(ids => this.props.onMessagesRead?.(ids));
    }
    this.readObserver.observe(root.querySelectorAll('[data-readable-message]'));
  }

  render() {
	const { props, onScroll } = this;

	this.devMode = props.appState.devMode;


  var modeText = false;
  if (!props.appState.checked || (props.appState.checked && props.appState.mode.text)) modeText = true;

	let messageList; 
	var previousUser = '';
	var previousTime = 0;
	var previousID = 0;

	this.messageRefs = {};
	this.mIDs = [];

	if (props.messages.length>0)
	 messageList = (<ul className="chatMessageList" ref="messageList" key="messageList" onScroll={onScroll}
	   role="log" aria-label="Conversation messages" aria-live="polite" aria-relevant="additions">
	  {props.messages.map( (messageObj) => {
		  if (!messageObj || messageObj.ID === undefined || messageObj.ID === null) return '';

		  //skip modeText if not active
		  if (messageObj.modeText && !modeText) return '';

		  //skip duplicate
		  if (previousID === messageObj.ID) return '';  //previous
		  if  (this.mIDs.indexOf(messageObj.ID) >= 0) return ''; //already show

		  const message = { ...messageObj };

		  if (modeText && message.modeText)
		  {
			message.text = props.appState.tooltip || '';
			message.url = props.appState.tooltipURL;
			message.image = props.appState.tooltipImage;
		  }

		  if (!this.messageRefs[message.ID]) this.messageRefs[message.ID] = React.createRef();
		
		  const output = <ChatMessage txt={this.txt} messageRef={this.messageRefs[message.ID]} messageClick={this.messageClick} messageEdit={props.messageEdit} messageScroll={this.messageScroll} darkMode={props.appState.config.darkMode} contactID={props.appState.contact.id} message={message} key={message.ID} previousUser={previousUser} previousTime={previousTime} appState={props.appState} appStateUpdate={props.appStateUpdate} />

		  previousUser = message.contactName + '#' + message.contactID;
		  previousTime = Number(message.time) || 0;
		  previousID = message.ID;

		  //output
		 this.mIDs.push(previousID); //remember displayed
		 return Number(message.ID) === props.unreadFromId
		   ? <React.Fragment key={message.ID}><li className="vwsUnreadDivider">{this.txt('Unread messages')}</li>{output}</React.Fragment>
		   : output;

	  })
	  }
	</ul>);
	else messageList = (
<ul className="chatMessageList" key="messageList" ref="messageList" onScroll={onScroll}>
  <li className="chatMessage" key="0">  
	  <span>No Messages.</span>
  </li>
</ul>);



	return (
	  <div className="messageListContainer"> 
			{messageList}
	  </div>
	);
  }

}
